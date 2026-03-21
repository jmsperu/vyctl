<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorController extends Controller
{
    // ─── Authenticated: Setup Pages ───────────────────────────────

    public function setup()
    {
        $user = Auth::user();

        return Inertia::render('Account/Security', [
            'twoFactorType' => $user->two_factor_type,
            'twoFactorConfirmed' => $user->two_factor_confirmed_at !== null,
            'duoUsername' => $user->duo_username,
            'duoEnabled' => SystemSetting::getBool('duo_enabled'),
        ]);
    }

    public function enableTotp(Request $request)
    {
        $user = $request->user();
        $google2fa = new Google2FA();

        $secret = $google2fa->generateSecretKey();

        // Store the secret temporarily (not yet confirmed)
        $user->two_factor_secret = $secret;
        $user->two_factor_type = 'totp';
        $user->two_factor_confirmed_at = null;
        $user->save();

        // Generate QR code URL
        $qrCodeUrl = $google2fa->getQRCodeUrl('VyCTL', $user->email, $secret);

        // Render QR as SVG data URI
        $renderer = new ImageRenderer(
            new RendererStyle(200),
            new SvgImageBackEnd()
        );
        $writer = new Writer($renderer);
        $svg = $writer->writeString($qrCodeUrl);
        $dataUri = 'data:image/svg+xml;base64,' . base64_encode($svg);

        return back()->with('flash', [
            'totpSetup' => [
                'qrCode' => $dataUri,
                'secret' => $secret,
            ],
        ]);
    }

    public function confirmTotp(Request $request)
    {
        $request->validate([
            'code' => 'required|string|size:6',
        ]);

        $user = $request->user();
        $google2fa = new Google2FA();

        $valid = $google2fa->verifyKey($user->two_factor_secret, $request->code);

        if (! $valid) {
            return back()->withErrors(['code' => 'Invalid verification code. Please try again.']);
        }

        $user->two_factor_confirmed_at = now();
        $user->save();

        $codes = $user->generateRecoveryCodes();

        return back()->with('flash', [
            'recoveryCodes' => $codes,
            'success' => 'Two-factor authentication has been enabled.',
        ]);
    }

    public function enableDuo(Request $request)
    {
        $request->validate([
            'duo_username' => 'required|string|max:255',
        ]);

        $user = $request->user();
        $user->two_factor_type = 'duo';
        $user->duo_username = $request->duo_username;
        $user->two_factor_confirmed_at = now();
        $user->save();

        $codes = $user->generateRecoveryCodes();

        return back()->with('flash', [
            'recoveryCodes' => $codes,
            'success' => 'Duo Security has been enabled.',
        ]);
    }

    public function disable(Request $request)
    {
        $request->validate([
            'password' => 'required|string',
        ]);

        $user = $request->user();

        if (! Hash::check($request->password, $user->password)) {
            return back()->withErrors(['password' => 'The password is incorrect.']);
        }

        $user->two_factor_type = null;
        $user->two_factor_secret = null;
        $user->two_factor_recovery_codes = null;
        $user->duo_username = null;
        $user->two_factor_confirmed_at = null;
        $user->save();

        return back()->with('flash', [
            'success' => 'Two-factor authentication has been disabled.',
        ]);
    }

    public function recoveryCodes(Request $request)
    {
        $user = $request->user();

        if (! $user->hasTwoFactor()) {
            return back()->withErrors(['error' => 'Two-factor authentication is not enabled.']);
        }

        return response()->json([
            'codes' => $user->two_factor_recovery_codes,
        ]);
    }

    public function regenerateRecoveryCodes(Request $request)
    {
        $user = $request->user();

        if (! $user->hasTwoFactor()) {
            return back()->withErrors(['error' => 'Two-factor authentication is not enabled.']);
        }

        $codes = $user->generateRecoveryCodes();

        return response()->json([
            'codes' => $codes,
        ]);
    }

    // ─── Guest: Challenge Pages ───────────────────────────────────

    public function challenge(Request $request)
    {
        if (! $request->session()->has('2fa:user_id')) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/TwoFactorChallenge');
    }

    public function verify(Request $request)
    {
        $request->validate([
            'code' => 'nullable|string',
            'recovery_code' => 'nullable|string',
        ]);

        if (! $request->session()->has('2fa:user_id')) {
            return redirect()->route('login');
        }

        $user = User::findOrFail($request->session()->get('2fa:user_id'));

        // Try recovery code first
        if ($request->filled('recovery_code')) {
            return $this->verifyRecoveryCode($request, $user);
        }

        if (! $request->filled('code')) {
            return back()->withErrors(['code' => 'Please enter a verification code.']);
        }

        $google2fa = new Google2FA();
        $valid = $google2fa->verifyKey($user->two_factor_secret, $request->code);

        if (! $valid) {
            return back()->withErrors(['code' => 'Invalid verification code.']);
        }

        return $this->completeTwoFactorLogin($request, $user);
    }

    public function duoChallenge(Request $request)
    {
        if (! $request->session()->has('2fa:user_id')) {
            return redirect()->route('login');
        }

        $user = User::findOrFail($request->session()->get('2fa:user_id'));

        // Initiate Duo push
        $this->sendDuoPush($user);

        return Inertia::render('Auth/DuoChallenge', [
            'duoUsername' => $user->duo_username,
        ]);
    }

    public function duoVerify(Request $request)
    {
        // Recovery code path
        if ($request->filled('recovery_code')) {
            if (! $request->session()->has('2fa:user_id')) {
                return response()->json(['status' => 'error', 'message' => 'Session expired.'], 401);
            }
            $user = User::findOrFail($request->session()->get('2fa:user_id'));
            return $this->verifyRecoveryCode($request, $user);
        }

        if (! $request->session()->has('2fa:user_id')) {
            return response()->json(['status' => 'error', 'message' => 'Session expired.'], 401);
        }

        $user = User::findOrFail($request->session()->get('2fa:user_id'));

        $result = $this->checkDuoAuth($user);

        if ($result === 'allow' || $result === 'success') {
            $this->completeTwoFactorLogin($request, $user);
            return response()->json(['status' => 'success', 'redirect' => route('dashboard')]);
        }

        if ($result === 'waiting') {
            return response()->json(['status' => 'waiting']);
        }

        return response()->json(['status' => 'denied', 'message' => 'Duo authentication denied.']);
    }

    // ─── Private Helpers ──────────────────────────────────────────

    private function verifyRecoveryCode(Request $request, User $user)
    {
        $recoveryCode = $request->input('recovery_code');
        $codes = $user->two_factor_recovery_codes ?? [];

        $index = array_search($recoveryCode, $codes);

        if ($index === false) {
            if ($request->wantsJson()) {
                return response()->json(['status' => 'error', 'message' => 'Invalid recovery code.'], 422);
            }
            return back()->withErrors(['recovery_code' => 'Invalid recovery code.']);
        }

        // Remove the used code
        unset($codes[$index]);
        $user->two_factor_recovery_codes = array_values($codes);
        $user->save();

        if ($request->wantsJson()) {
            $this->completeTwoFactorLogin($request, $user);
            return response()->json(['status' => 'success', 'redirect' => route('dashboard')]);
        }

        return $this->completeTwoFactorLogin($request, $user);
    }

    private function completeTwoFactorLogin(Request $request, User $user)
    {
        $remember = $request->session()->get('2fa:remember', false);

        $request->session()->forget('2fa:user_id');
        $request->session()->forget('2fa:remember');

        Auth::login($user, $remember);
        $request->session()->regenerate();

        if ($user->slug && !$user->isAdmin()) {
            return redirect()->intended($user->getSubdomainUrl() . '/dashboard');
        }

        return redirect()->intended(route('dashboard'));
    }

    private function sendDuoPush(User $user): void
    {
        $ikey = SystemSetting::get('duo_integration_key');
        $skey = SystemSetting::get('duo_secret_key');
        $host = SystemSetting::get('duo_api_hostname');

        if (! $ikey || ! $skey || ! $host) {
            return;
        }

        try {
            $date = gmdate('r');
            $method = 'POST';
            $path = '/auth/v2/auth';

            $params = [
                'username' => $user->duo_username,
                'factor' => 'push',
                'device' => 'auto',
                'async' => '1',
            ];

            ksort($params);
            $canon = implode("\n", [$date, $method, strtolower($host), $path, http_build_query($params)]);
            $sig = hash_hmac('sha1', $canon, $skey);

            Http::withBasicAuth($ikey, $sig)
                ->asForm()
                ->post("https://{$host}{$path}", $params);
        } catch (\Exception $e) {
            // Duo push failed silently — user can retry or use recovery code
        }
    }

    private function checkDuoAuth(User $user): string
    {
        $ikey = SystemSetting::get('duo_integration_key');
        $skey = SystemSetting::get('duo_secret_key');
        $host = SystemSetting::get('duo_api_hostname');

        if (! $ikey || ! $skey || ! $host) {
            return 'denied'; // If Duo is not configured, deny access
        }

        try {
            $date = gmdate('r');
            $method = 'POST';
            $path = '/auth/v2/auth';

            $params = [
                'username' => $user->duo_username,
                'factor' => 'push',
                'device' => 'auto',
            ];

            ksort($params);
            $canon = implode("\n", [$date, $method, strtolower($host), $path, http_build_query($params)]);
            $sig = hash_hmac('sha1', $canon, $skey);

            $response = Http::withBasicAuth($ikey, $sig)
                ->asForm()
                ->timeout(10)
                ->post("https://{$host}{$path}", $params);

            $data = $response->json();

            if (isset($data['response']['result'])) {
                return $data['response']['result'];
            }

            if (isset($data['response']['status'])) {
                return $data['response']['status'] === 'pushed' ? 'waiting' : 'denied';
            }

            return 'waiting';
        } catch (\Exception $e) {
            return 'waiting';
        }
    }
}
