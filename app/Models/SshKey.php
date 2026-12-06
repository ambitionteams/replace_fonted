<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A client's OpenSSH public key. Installed for root when they reinstall a VPS (where the panel supports it). */
class SshKey extends Model
{
    public const TYPES = ['ssh-ed25519', 'ssh-rsa', 'ecdsa-sha2-nistp256', 'ecdsa-sha2-nistp384', 'ecdsa-sha2-nistp521', 'sk-ssh-ed25519@openssh.com', 'sk-ecdsa-sha2-nistp256@openssh.com'];

    protected $fillable = ['name', 'public_key', 'fingerprint'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Checks a pasted key and returns [normalised "type base64 comment", "SHA256:…"] or null when it isn't a public key.
     * The base64 blob must decode and start with the same key type, which rules out typos and private keys.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function parse(string $input): ?array
    {
        $parts = preg_split('/\s+/', trim($input), 3);
        if (count($parts) < 2 || ! in_array($parts[0], self::TYPES, true)) {
            return null;
        }
        $blob = base64_decode($parts[1], true);
        if ($blob === false || strlen($blob) < 20) {
            return null;
        }
        $len = unpack('N', substr($blob, 0, 4))[1] ?? 0;
        if (substr($blob, 4, $len) !== $parts[0]) {
            return null;
        }
        $comment = isset($parts[2]) ? mb_substr(preg_replace('/[^\x20-\x7E]/', '', $parts[2]), 0, 100) : '';

        return [trim($parts[0].' '.$parts[1].' '.$comment), 'SHA256:'.rtrim(base64_encode(hash('sha256', $blob, true)), '=')];
    }
}
