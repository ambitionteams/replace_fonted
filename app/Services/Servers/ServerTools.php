<?php

namespace App\Services\Servers;

use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Dns\SshShell;
use App\Services\Support\TicketService;
use App\Services\Virtualization\VpsManager;
use App\Services\Virtualization\VpsStatus;
use App\Support\Audit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Control panel for a VPS staff built by hand and handed over with its root login (owner 2026-12-14), until it runs
 * on our own KVM node: live usage, reboot, password reset and a web terminal, all over SSH with the saved login.
 * There is no hypervisor behind it, so start / force power off / a VNC screen are not possible here: a frozen server
 * gets a "force restart" ticket for our team instead. Every action is audited; terminal commands are never logged
 * (they can hold the client's own secrets), only that one ran and its exit code.
 */
class ServerTools
{
    /** Terminal output kept per command (bytes). */
    public const OUTPUT_LIMIT = 65536;

    public const COMMAND_TIMEOUT = 45;

    public function __construct(private readonly ServerShellFactory $shells, private readonly TicketService $tickets) {}

    /**
     * Live reading, cached for a few seconds as a plain array.
     *
     * @return array{status: VpsStatus, problem: ?string}
     */
    public function status(Service $service, bool $fresh = false): array
    {
        $key = "server-status:{$service->id}";
        if ($fresh) {
            Cache::forget($key);
        }
        $cached = Cache::remember($key, (int) config('virtualization.ssh_status_cache_seconds', 20), function () use ($service) {
            try {
                [, $output] = $this->shells->make($service)->run(self::STATUS_SCRIPT, 20);

                return ['status' => get_object_vars($this->parseStatus($output, $service)), 'problem' => null];
            } catch (ServerShellException $e) {
                return ['status' => get_object_vars(new VpsStatus('unknown', ipv4: array_filter([(string) $service->ip_address]))), 'problem' => $e->problem];
            }
        });

        return ['status' => new VpsStatus(...$cached['status']), 'problem' => $cached['problem']];
    }

    /** @return array{0: bool, 1: string} */
    public function reboot(Service $service): array
    {
        return $this->act($service, 'server.reboot', function (ServerShell $shell) {
            // Detached with a short delay so the SSH call returns before the network goes down.
            [$exit, $output] = $shell->run("nohup sh -c 'sleep 2; systemctl reboot || shutdown -r now || reboot' >/dev/null 2>&1 &\necho queued", 20, sudo: true);
            if ($exit !== 0 || ! str_contains($output, 'queued')) {
                throw new ServerShellException('command', 'reboot was refused: '.Str::limit(trim($output), 160));
            }

            return 'Your server is rebooting. It is usually back within two minutes.';
        });
    }

    /** @return array{0: bool, 1: string, 2: ?string} [ok, message, new password] */
    public function resetPassword(Service $service): array
    {
        $password = app(VpsManager::class)->password();
        [$ok, $message] = $this->act($service, 'server.password', function (ServerShell $shell) use ($service, $password) {
            $line = SshShell::q($service->username.':'.$password);
            [$exit, $output] = $shell->run("printf '%s\\n' {$line} | chpasswd && echo changed", 20, sudo: true);
            if ($exit !== 0 || ! str_contains($output, 'changed')) {
                throw new ServerShellException('command', 'chpasswd failed: '.Str::limit(trim($output), 160));
            }
            $service->forceFill(['password' => $password])->save();

            return 'The password for '.$service->username.' was changed.';
        });

        return [$ok, $message, $ok ? $password : null];
    }

    /**
     * The client changed the password on the server themselves: check it logs in, then keep it (encrypted).
     *
     * @return array{0: bool, 1: string}
     */
    public function savePassword(Service $service, string $password): array
    {
        try {
            $this->shells->make($service, $password)->run('echo ok', 15);
        } catch (ServerShellException $e) {
            Audit::log('server.saved_password_failed', $service, ['problem' => $e->problem]);

            return [false, match ($e->problem) {
                'login' => 'The server did not accept that password. Check it and try again.',
                'hostkey' => 'The server\'s identity changed, so we did not send the password. Please open a ticket.',
                default => 'We could not reach your server just now. Please try again in a minute.',
            }];
        }
        $service->forceFill(['password' => $password])->save();
        Cache::forget("server-status:{$service->id}");
        Audit::log('server.saved_password', $service);

        return [true, 'Saved. The control panel uses the new password from now on.'];
    }

    /**
     * Runs one command for the web terminal. A plain `cd` only moves the working folder; everything else runs in that
     * folder with no keyboard input and a time limit.
     *
     * @return array{ok: bool, output: string, exit: ?int, cwd: string, timed_out: bool}
     */
    public function terminal(Service $service, string $command, string $cwd): array
    {
        $cwd = $cwd !== '' ? $cwd : '~';
        $enter = $cwd === '~' ? 'cd ~' : 'cd '.SshShell::q($cwd).' 2>/dev/null || cd ~';

        if (preg_match('/^\s*cd(?:\s+("[^"$`]*"|\'[^\']*\'|[^\s;&|<>`$()"\']+))?\s*$/', $command, $m)) {
            $target = isset($m[1]) ? trim($m[1], " \t\"'") : '~';
            $go = in_array($target, ['', '~'], true) ? 'cd ~' : (str_starts_with($target, '~/') ? 'cd ~ && cd '.SshShell::q(substr($target, 2)) : 'cd '.SshShell::q($target));
            $script = "{$enter}\n{$go} && pwd";
        } else {
            $limit = self::COMMAND_TIMEOUT;
            $script = "export TERM=dumb PAGER=cat SYSTEMD_PAGER=cat GIT_PAGER=cat DEBIAN_FRONTEND=noninteractive COLUMNS=120\n"
                ."exec </dev/null\n{$enter}\n"
                ."timeout -k 5 {$limit} bash -c ".SshShell::q($command)." 2>&1\n"
                .'printf "\n__AH_PWD__%s" "$(pwd)"';
        }

        try {
            [$exit, $output, $timedOut] = $this->shells->make($service)->run($script, self::COMMAND_TIMEOUT + 10);
        } catch (ServerShellException $e) {
            Audit::log('server.terminal_failed', $service, ['problem' => $e->problem]);

            return ['ok' => false, 'output' => self::problemText($e->problem), 'exit' => null, 'cwd' => $cwd, 'timed_out' => false];
        }

        $output = preg_replace('/\e\[[0-9;?]*[ -\/]*[@-~]|\e\][^\a]*\a|\r(?!\n)/', '', $output) ?? $output;
        if (isset($m[0]) && $m[0] !== '') {
            $lines = preg_split('/\R/', trim($output));
            $newCwd = $exit === 0 ? (string) end($lines) : $cwd;
            $output = $exit === 0 ? '' : trim($output);
        } else {
            $newCwd = $cwd;
            if (preg_match('/\n?__AH_PWD__(.*)$/s', $output, $p)) {
                $newCwd = trim($p[1]) ?: $cwd;
                $output = substr($output, 0, -strlen($p[0]));
            }
            if ($exit === 124 && ! $timedOut) {
                $output .= "\n[Stopped after ".self::COMMAND_TIMEOUT." seconds. For long jobs use PuTTY, or run it with nohup in the background.]";
            }
        }
        if (strlen($output) > self::OUTPUT_LIMIT) {
            $output = substr($output, 0, self::OUTPUT_LIMIT)."\n[Output cut at 64 KB.]";
        }
        Audit::log('server.terminal', $service, ['exit' => $exit]);

        return ['ok' => true, 'output' => mb_scrub(rtrim($output, "\n")), 'exit' => $exit, 'cwd' => $newCwd, 'timed_out' => $timedOut];
    }

    /** The server does not answer: opens (or reuses) a high-priority ticket so our team restarts it from the host. */
    public function requestForceRestart(Service $service, User $user, string $note = ''): Ticket
    {
        $subject = 'Force restart request: '.$service->ip_address;
        $open = Ticket::where('user_id', $user->id)->where('service_id', $service->id)->where('subject', $subject)
            ->whereNotIn('status', ['closed'])->where('created_at', '>=', now()->subDay())->latest()->first();
        if ($open) {
            return $open;
        }
        $body = "Please force restart my server {$service->ip_address} ({$service->name()}). It does not respond.";
        if (trim($note) !== '') {
            $body .= "\n\nDetails: ".trim($note);
        }
        $ticket = $this->tickets->open($user, 'support', $subject, $body, $service->id, 'high');
        Audit::log('server.force_restart_requested', $service, ['ticket' => $ticket->number]);

        return $ticket;
    }

    public static function problemText(?string $problem): string
    {
        return match ($problem) {
            'login' => 'We could not log in to your server with the saved password. If you changed it, save the new one under Password.',
            'hostkey' => 'Your server\'s identity changed, so we did not send the password. Please open a ticket so our team can confirm it.',
            'unreachable' => 'Your server is not answering on its SSH port. It may be rebooting, frozen or blocked by a firewall.',
            default => 'Your server did not accept that just now. Please try again in a minute, or open a ticket.',
        };
    }

    /** @return array{0: bool, 1: string} */
    private function act(Service $service, string $action, callable $call): array
    {
        try {
            $message = $call($this->shells->make($service));
        } catch (ServerShellException $e) {
            report($e);
            Audit::log($action.'_failed', $service, ['problem' => $e->problem, 'error' => Str::limit($e->getMessage(), 200)]);

            return [false, self::problemText($e->problem)];
        }
        Cache::forget("server-status:{$service->id}");
        Audit::log($action, $service);

        return [true, $message];
    }

    private function parseStatus(string $output, Service $service): VpsStatus
    {
        $v = ['ip4' => [], 'ip6' => []];
        foreach (preg_split('/\R/', $output) as $line) {
            if (! str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $value = trim($value, " \t\"");
            in_array($key, ['ip4', 'ip6'], true) ? $v[$key][] = $value : $v[$key] = $value;
        }
        $int = fn (string $k) => isset($v[$k]) && is_numeric($v[$k]) ? (int) $v[$k] : null;
        $cpu = $int('cpu_total') ? round(100 * $int('cpu_busy') / $int('cpu_total'), 1) : null;
        $ipv4 = array_values(array_unique(array_filter([(string) $service->ip_address, ...$v['ip4']])));

        return new VpsStatus(
            state: 'running',
            hostname: ($v['host'] ?? '') ?: null,
            ipv4: $ipv4,
            ipv6: array_values(array_filter($v['ip6'], fn ($ip) => ! str_starts_with(strtolower($ip), 'fe80'))),
            os: ($v['os'] ?? '') ?: $service->providerData('vps.os'),
            cpuPercent: $cpu === null ? null : max(0, min(100, $cpu)),
            cpuCores: $int('cores'),
            ramUsed: $int('mem_used'),
            ramTotal: $int('mem_total'),
            diskUsed: $int('disk_used'),
            diskTotal: $int('disk_total'),
            diskRead: $int('io_read'),
            diskWrite: $int('io_write'),
            bandwidthUsed: $int('net'),
            bandwidthLimit: null,
            bandwidthPeriod: 'Since last boot',
            uptime: $int('uptime'),
        );
    }

    /** Read-only facts as key=value lines; no sudo needed. */
    private const STATUS_SCRIPT = <<<'SH'
. /etc/os-release 2>/dev/null; echo "os=${PRETTY_NAME:-}"
echo "host=$(hostname -f 2>/dev/null || hostname)"
echo "uptime=$(cut -d. -f1 /proc/uptime)"
echo "cores=$(nproc 2>/dev/null)"
read -r _ a b c d e f g h _ < /proc/stat; t1=$((a+b+c+d+e+f+g+h)); i1=$((d+e)); sleep 1
read -r _ a b c d e f g h _ < /proc/stat; t2=$((a+b+c+d+e+f+g+h)); i2=$((d+e))
echo "cpu_total=$((t2-t1))"; echo "cpu_busy=$((t2-t1-(i2-i1)))"
awk '/^MemTotal:/{t=$2} /^MemAvailable:/{a=$2} END{printf "mem_total=%.0f\nmem_used=%.0f\n", t*1024, (t-a)*1024}' /proc/meminfo
df -P -B1 / 2>/dev/null | awk 'NR==2{print "disk_total="$2; print "disk_used="$3}'
awk '$3 ~ /^(sd[a-z]+|vd[a-z]+|xvd[a-z]+|nvme[0-9]+n[0-9]+)$/ {r+=$6; w+=$10} END{printf "io_read=%.0f\nio_write=%.0f\n", r*512, w*512}' /proc/diskstats 2>/dev/null
tail -n +3 /proc/net/dev | sed 's/:/ /' | awk '$1!="lo"{n+=$2+$10} END{printf "net=%.0f\n", n}'
ip -o addr show scope global 2>/dev/null | awk '{split($4,a,"/"); print ($3=="inet6" ? "ip6=" : "ip4=") a[1]}'
SH;
}
