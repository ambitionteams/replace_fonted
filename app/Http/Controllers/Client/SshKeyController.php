<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\SshKey;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** SSH Key Manager: public keys saved on the account, offered on every VPS reinstall. */
class SshKeyController extends Controller
{
    use Concerns;

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('ssh', [
            'name' => ['required', 'string', 'max:60'],
            'public_key' => ['required', 'string', 'max:16000'],
        ]);
        $user = $request->user();
        $parsed = SshKey::parse($data['public_key']);

        $error = match (true) {
            $parsed === null => 'That is not an OpenSSH public key. Paste the contents of your .pub file (it starts with ssh-ed25519, ssh-rsa or ecdsa-sha2-…).',
            $user->sshKeys()->where('fingerprint', $parsed[1])->exists() => 'You have already added this key.',
            $user->sshKeys()->count() >= (int) config('virtualization.max_ssh_keys') => 'You can keep up to '.config('virtualization.max_ssh_keys').' keys. Delete one first.',
            default => null,
        };
        if ($error) {
            return back()->withErrors(['public_key' => $error], 'ssh')->withInput();
        }

        $key = $user->sshKeys()->create(['name' => $data['name'], 'public_key' => $parsed[0], 'fingerprint' => $parsed[1]]);
        Audit::log('ssh_key.added', $key, ['fingerprint' => $parsed[1]]);

        return back()->with('status', "SSH key \"{$key->name}\" added. It will be installed the next time you reinstall a server.");
    }

    public function destroy(SshKey $key): RedirectResponse
    {
        $this->own($key);
        $key->delete();
        Audit::log('ssh_key.deleted', null, ['fingerprint' => $key->fingerprint]);

        return back()->with('status', "SSH key \"{$key->name}\" deleted.");
    }
}
