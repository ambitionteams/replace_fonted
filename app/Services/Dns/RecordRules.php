<?php

namespace App\Services\Dns;

use App\Models\DnsRecord;
use App\Models\Domain;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Validation and normalising for one DNS record, shared by the client and admin zone editors. */
class RecordRules
{
    private const HOST = '/^(\*\.)?([a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\.?$/i';

    /** @return array validated + normalised record attributes */
    public static function validate(Request $request, Domain $domain, string $bag = 'dns', ?DnsRecord $ignore = null): array
    {
        $type = strtoupper((string) $request->input('type'));
        $request->merge(['type' => $type, 'name' => self::relativeName((string) $request->input('name'), $domain->name)]);

        $data = $request->validateWithBag($bag, [
            'type' => ['required', Rule::in(DnsRecord::TYPES)],
            'name' => ['nullable', 'string', 'max:253', 'regex:/^(@|\*|(\*\.)?[a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9])?(\.[a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9])?)*)$/i'],
            'content' => ['required', 'string', 'max:2048', self::contentRule($type)],
            'ttl' => ['required', 'integer', Rule::in(array_keys(DnsRecord::TTLS))],
            'priority' => [Rule::requiredIf(in_array($type, ['MX', 'SRV'], true)), 'nullable', 'integer', 'min:0', 'max:65535'],
            'proxied' => ['nullable', 'boolean'],
        ], [
            'name.regex' => 'Use @ for the domain itself, or a label like www, mail or _sip._tcp.',
            'priority.required' => 'MX and SRV records need a priority, like 10.',
        ]);

        $name = strtolower($data['name'] ?: '@');
        $errors = [];
        if ($type === 'NS' && $name === '@') {
            $errors['name'] = 'Nameservers for the domain itself are set under Nameservers. NS records here delegate a subdomain.';
        }
        if ($type === 'SRV' && ! preg_match('/^_[a-z0-9-]+\._(tcp|udp|tls)(\.|$)/i', $name)) {
            $errors['name'] = 'SRV names look like _sip._tcp or _sip._tcp.office.';
        }
        $clash = $domain->dnsRecords()->where('name', $name)->when($ignore, fn ($q) => $q->whereKeyNot($ignore->id));
        if ($type === 'CNAME' && (clone $clash)->exists()) {
            $errors['name'] = 'A CNAME cannot share its name with other records. Remove the others or pick another name.';
        } elseif ($type !== 'CNAME' && (clone $clash)->where('type', 'CNAME')->exists()) {
            $errors['name'] = 'This name already has a CNAME record, which cannot share its name.';
        }
        if ($type === 'CNAME' && $name === '@' && $domain->dnsProvider?->driver !== 'cloudflare') {
            $errors['name'] = 'A CNAME cannot sit on the domain itself. Use an A record for @.';
        }
        if ($errors) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors)->errorBag($bag);
        }

        $proxied = in_array($type, DnsRecord::PROXYABLE, true) && $domain->dnsProvider?->driver === 'cloudflare' && ! empty($data['proxied']);

        return [
            'type' => $type,
            'name' => $name,
            'content' => self::normaliseContent($type, trim($data['content'])),
            'ttl' => $proxied ? 1 : (int) $data['ttl'],
            'priority' => in_array($type, ['MX', 'SRV'], true) ? (int) $data['priority'] : null,
            'proxied' => $proxied,
        ];
    }

    /** "www.example.in" or "www.example.in." on example.in -> "www"; the zone itself -> "@". */
    public static function relativeName(string $name, string $zone): string
    {
        $name = strtolower(rtrim(trim($name), '.'));
        if ($name === '' || $name === $zone) {
            return '@';
        }

        return str_ends_with($name, '.'.$zone) ? substr($name, 0, -strlen($zone) - 1) : $name;
    }

    private static function normaliseContent(string $type, string $content): string
    {
        return match ($type) {
            'CNAME', 'MX', 'NS' => strtolower(rtrim($content, '.')),
            'AAAA' => strtolower($content),
            'TXT' => str_starts_with($content, '"') && str_ends_with($content, '"') && strlen($content) > 1 ? substr($content, 1, -1) : $content,
            default => preg_replace('/\s+/', ' ', $content),
        };
    }

    private static function contentRule(string $type): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($type) {
            $value = trim((string) $value);
            [$ok, $message] = match ($type) {
                'A' => [filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false, 'Enter an IPv4 address like 203.0.113.10.'],
                'AAAA' => [filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false, 'Enter an IPv6 address like 2001:db8::1.'],
                'CNAME', 'MX', 'NS' => [(bool) preg_match(self::HOST, $value), 'Enter a hostname like mail.example.com.'],
                'SRV' => [(bool) preg_match('/^\d{1,5}\s+\d{1,5}\s+(\.|([a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\.?)$/i', $value), 'Enter weight, port and target, like 5 5060 sip.example.com.'],
                'CAA' => [(bool) preg_match('/^(0|128)\s+(issue|issuewild|iodef)\s+"?[^"\s]+"?$/i', $value), 'Enter flags, tag and value, like 0 issue "letsencrypt.org".'],
                default => [! preg_match('/[\r\n]/', $value), 'Enter the value on one line.'],
            };
            if (! $ok) {
                $fail($message);
            }
        };
    }
}
