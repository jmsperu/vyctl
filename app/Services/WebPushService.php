<?php

namespace App\Services;

use App\Models\PushSubscription;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WebPushService
{
    public function sendToUser(int $userId, string $title, string $body, ?string $url = null, ?string $icon = null): void
    {
        $subscriptions = PushSubscription::where('user_id', $userId)->get();

        foreach ($subscriptions as $subscription) {
            $this->sendNotification($subscription, $title, $body, $url, $icon);
        }
    }

    public function sendToAll(string $title, string $body, ?string $url = null): void
    {
        $subscriptions = PushSubscription::all();

        foreach ($subscriptions as $subscription) {
            $this->sendNotification($subscription, $title, $body, $url);
        }
    }

    private function sendNotification(PushSubscription $subscription, string $title, string $body, ?string $url = null, ?string $icon = null): void
    {
        try {
            $payload = json_encode([
                'title' => $title,
                'body' => $body,
                'url' => $url ?? '/',
                'icon' => $icon ?? '/favicon.ico',
                'badge' => '/favicon.ico',
                'timestamp' => now()->getTimestampMs(),
            ]);

            $vapidPublicKey = config('services.webpush.vapid_public_key');
            $vapidPrivateKey = config('services.webpush.vapid_private_key');
            $vapidSubject = config('services.webpush.vapid_subject');

            if (empty($vapidPublicKey) || empty($vapidPrivateKey)) {
                Log::debug('WebPushService: VAPID keys not configured');
                return;
            }

            // Parse the endpoint URL for the audience
            $parsedUrl = parse_url($subscription->endpoint);
            $audience = $parsedUrl['scheme'] . '://' . $parsedUrl['host'];

            // Build JWT for VAPID authentication
            $header = $this->base64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
            $jwtPayload = $this->base64UrlEncode(json_encode([
                'aud' => $audience,
                'exp' => time() + 86400,
                'sub' => $vapidSubject,
            ]));

            $signingInput = $header . '.' . $jwtPayload;

            // Decode the VAPID private key (base64url-encoded 32 bytes)
            $privateKeyBytes = $this->base64UrlDecode($vapidPrivateKey);

            // Build the PEM-encoded EC private key
            $pem = $this->buildEcPrivateKeyPem($privateKeyBytes);

            $privateKey = openssl_pkey_get_private($pem);
            if (!$privateKey) {
                Log::warning('WebPushService: Invalid VAPID private key');
                return;
            }

            openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);

            // Convert DER signature to raw r||s format (64 bytes)
            $rawSignature = $this->derToRaw($signature);
            $jwt = $signingInput . '.' . $this->base64UrlEncode($rawSignature);

            // Decode the public key for the Authorization header
            $vapidPublicKeyDecoded = $this->base64UrlDecode($vapidPublicKey);

            // Encrypt the payload using the subscription keys
            $encrypted = $this->encryptPayload(
                $payload,
                $this->base64UrlDecode($subscription->p256dh_key),
                $this->base64UrlDecode($subscription->auth_token)
            );

            if ($encrypted === null) {
                Log::warning('WebPushService: Failed to encrypt payload');
                return;
            }

            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => 'vapid t=' . $jwt . ', k=' . $vapidPublicKey,
                    'Content-Encoding' => 'aes128gcm',
                    'Content-Type' => 'application/octet-stream',
                    'TTL' => '86400',
                    'Urgency' => 'high',
                ])
                ->withBody($encrypted, 'application/octet-stream')
                ->post($subscription->endpoint);

            // If the endpoint is gone (404/410), remove the stale subscription
            if (in_array($response->status(), [404, 410])) {
                $subscription->delete();
                Log::debug('WebPushService: Removed stale subscription', ['endpoint' => $subscription->endpoint]);
            }
        } catch (\Exception $e) {
            Log::warning('WebPushService: Push send failed', [
                'error' => $e->getMessage(),
                'endpoint' => $subscription->endpoint,
            ]);
        }
    }

    private function encryptPayload(string $payload, string $userPublicKey, string $userAuth): ?string
    {
        try {
            // Generate a local ECDH key pair
            $localKey = openssl_pkey_new([
                'curve_name' => 'prime256v1',
                'private_key_type' => OPENSSL_KEYTYPE_EC,
            ]);

            if (!$localKey) {
                return null;
            }

            $localKeyDetails = openssl_pkey_get_details($localKey);
            $localPublicKey = chr(4) . str_pad($localKeyDetails['ec']['x'], 32, chr(0), STR_PAD_LEFT)
                . str_pad($localKeyDetails['ec']['y'], 32, chr(0), STR_PAD_LEFT);

            // Build PEM for the subscriber's public key
            $subscriberPem = $this->buildEcPublicKeyPem($userPublicKey);
            $subscriberKey = openssl_pkey_get_public($subscriberPem);

            if (!$subscriberKey) {
                return null;
            }

            // Derive shared secret via ECDH
            $sharedSecret = openssl_pkey_derive($subscriberKey, $localKey, 32);

            if ($sharedSecret === false) {
                return null;
            }

            // Generate a 16-byte salt
            $salt = random_bytes(16);

            // PRK = HKDF-Extract(auth, shared_secret)
            $prk = hash_hmac('sha256', $sharedSecret, $userAuth, true);

            // IKM for content encryption key info
            $cekInfo = "Content-Encoding: aes128gcm\x00" . "P-256\x00"
                . pack('n', strlen($userPublicKey)) . $userPublicKey
                . pack('n', strlen($localPublicKey)) . $localPublicKey;

            // Derive the content encryption key (16 bytes) and nonce (12 bytes)
            $ikm = $this->hkdfExpand($prk, "WebPush: info\x00" . $userPublicKey . $localPublicKey, 32);
            $prk2 = hash_hmac('sha256', $ikm, $salt, true);
            $cek = substr($this->hkdfExpand($prk2, "Content-Encoding: aes128gcm\x00", 16), 0, 16);
            $nonce = substr($this->hkdfExpand($prk2, "Content-Encoding: nonce\x00", 12), 0, 12);

            // Pad the payload (add \x02 delimiter for aes128gcm)
            $paddedPayload = $payload . "\x02";

            // Encrypt with AES-128-GCM
            $tag = '';
            $encrypted = openssl_encrypt($paddedPayload, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);

            if ($encrypted === false) {
                return null;
            }

            // Build the aes128gcm header: salt(16) + rs(4) + idlen(1) + keyid(65) + ciphertext + tag
            $recordSize = pack('N', 4096);
            $header = $salt . $recordSize . chr(strlen($localPublicKey)) . $localPublicKey;

            return $header . $encrypted . $tag;
        } catch (\Exception $e) {
            Log::warning('WebPushService: Encryption failed', ['error' => $e->getMessage()]);
            return null;
        }
    }

    private function hkdfExpand(string $prk, string $info, int $length): string
    {
        $t = '';
        $lastBlock = '';
        $counter = 1;

        while (strlen($t) < $length) {
            $lastBlock = hash_hmac('sha256', $lastBlock . $info . chr($counter), $prk, true);
            $t .= $lastBlock;
            $counter++;
        }

        return substr($t, 0, $length);
    }

    private function buildEcPrivateKeyPem(string $privateKeyBytes): string
    {
        // ASN.1 DER structure for EC private key with P-256 curve OID
        $der = "\x30\x41\x02\x01\x00\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01"
            . "\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07\x04\x27\x30\x25\x02\x01"
            . "\x01\x04\x20" . $privateKeyBytes;

        return "-----BEGIN EC PRIVATE KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END EC PRIVATE KEY-----\n";
    }

    private function buildEcPublicKeyPem(string $publicKeyBytes): string
    {
        // ASN.1 DER structure for EC public key with P-256 curve OID
        $der = "\x30\x59\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01"
            . "\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07\x03\x42\x00"
            . $publicKeyBytes;

        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    private function derToRaw(string $der): string
    {
        // Parse DER-encoded ECDSA signature to extract r and s values
        $offset = 2; // Skip SEQUENCE tag and length

        // Parse r
        $offset++; // Skip INTEGER tag
        $rLen = ord($der[$offset]);
        $offset++;
        $r = substr($der, $offset, $rLen);
        $offset += $rLen;

        // Parse s
        $offset++; // Skip INTEGER tag
        $sLen = ord($der[$offset]);
        $offset++;
        $s = substr($der, $offset, $sLen);

        // Pad/trim to 32 bytes each
        $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
        $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);

        return $r . $s;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/') . str_repeat('=', (4 - strlen($data) % 4) % 4));
    }
}
