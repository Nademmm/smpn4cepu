<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LoginController extends Controller
{
    /**
     * Tampilkan formulir portal masuk umum untuk seluruh pengguna sekolah.
     */
    public function showLoginForm(): View|RedirectResponse
    {
        if (Auth::check()) {
            /** @var User|null $user */
            $user = Auth::user();
            if ($user instanceof User) {
                return $this->redirectForAuthenticatedUser($user);
            }

            return redirect()->route('home');
        }

        return view('pages.auth.login');
    }

    /**
     * Proses autentikasi masuk dari portal terpadu.
     */
    public function login(Request $request): RedirectResponse
    {
        if (! $request->filled('login_id') && $request->filled('login')) {
            $request->merge(['login_id' => $request->input('login')]);
        }

        $validated = $request->validate([
            'login_id' => 'required|string',
            'password' => 'required|string',
        ], [
            'login_id.required' => 'Email atau NISN / Nama Akun wajib diisi.',
            'password.required' => 'Kata sandi akun wajib diisi.',
        ]);

        $loginInput = trim($validated['login_id']);
        $password = $validated['password'];
        $remember = $request->boolean('remember');

        $throttleKey = Str::lower($loginInput) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withInput($request->only('login_id', 'login', 'remember'))
                ->withErrors([
                    'login_id' => 'Terlalu banyak percobaan masuk. Silakan coba lagi dalam ' . $seconds . ' detik.',
                    'login' => 'Terlalu banyak percobaan masuk. Silakan coba lagi dalam ' . $seconds . ' detik.',
                ]);
        }

        // Cari user secara terarah menggunakan indeks spesifik (email / NISN / NIP) dengan eager-loading roles
        $candidates = collect();
        if (str_contains($loginInput, '@')) {
            $candidates = User::with('roles')->where('email', Str::lower($loginInput))->limit(5)->get();
        } elseif (ctype_digit($loginInput) && strlen($loginInput) <= 12) {
            $candidates = User::with('roles')->where('nisn', $loginInput)->limit(5)->get();
        } elseif (ctype_digit($loginInput) && strlen($loginInput) > 12) {
            $candidates = User::with('roles')->where('nip', $loginInput)->limit(5)->get();
        }

        if ($candidates->isEmpty()) {
            $candidates = User::with('roles')
                ->where('email', $loginInput)
                ->orWhere('nisn', $loginInput)
                ->orWhere('nip', $loginInput)
                ->limit(5)
                ->get();
        }

        if ($candidates->isEmpty()) {
            $candidates = User::with('roles')
                ->whereRaw('LOWER(name) = ?', [Str::lower($loginInput)])
                ->limit(10)
                ->get();
        }

        /** @var User|null $user */
        $user = $candidates->first(fn (User $candidate): bool => Hash::check($password, $candidate->password));

        if ($user) {
            if (in_array($user->status, ['alumni', 'mutasi_keluar'], true) && ! $user->canAccessPanel(\Filament\Facades\Filament::getPanel('admin'))) {
                $statusLabel = $user->status === 'alumni' ? 'Alumni (Sudah Lulus)' : 'Mutasi Keluar';

                return back()->withInput($request->only('login_id', 'login', 'remember'))
                    ->withErrors([
                        'login_id' => "Akun peserta didik ini berstatus {$statusLabel} sehingga tidak lagi aktif untuk masuk portal belajar.",
                    ]);
            }

            Auth::login($user, $remember);
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();

            $welcomeMessage = $user->canAccessPanel(\Filament\Facades\Filament::getPanel('admin'))
                ? 'Selamat datang kembali, ' . $user->name . '.'
                : 'Selamat datang, ' . $user->name . '! Anda berhasil masuk ke portal belajar.';

            return $this->redirectForAuthenticatedUser($user)->with('status', $welcomeMessage);
        }

        RateLimiter::hit($throttleKey, 60);

        return back()->withInput($request->only('login_id', 'login', 'remember'))
            ->withErrors([
                'login_id' => 'Akun atau kata sandi yang Anda masukkan tidak sesuai. Silakan periksa kembali atau hubungi pengelola sekolah.',
            ]);
    }

    /**
     * Keluar dari sesi akun aktif.
     */
    public function logout(Request $request): RedirectResponse
    {
        $redirectTo = (string) $request->input('redirect_to', '');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($redirectTo === 'login') {
            return redirect()->route('login')->with('status', 'Anda telah keluar. Silakan masuk menggunakan akun lain.');
        }

        return redirect('/')->with('status', 'Anda telah berhasil keluar dari portal akun.');
    }

    /**
     * Arahkan pengguna terautentikasi ke tujuan aman sesuai perannya,
     * mencegah url.intended lintas peran (misal siswa dilempar ke /admin -> 403).
     */
    private function redirectForAuthenticatedUser(User $user): RedirectResponse
    {
        $canAccessAdmin = $user->canAccessPanel(\Filament\Facades\Filament::getPanel('admin'));
        $defaultUrl = $canAccessAdmin
            ? route('filament.admin.pages.dashboard')
            : ($user->hasRole('siswa') ? route('quizzes') : route('home'));

        $intended = session()->pull('url.intended');
        if (is_string($intended) && $intended !== '') {
            $path = (string) parse_url($intended, PHP_URL_PATH);
            $normalizedPath = '/' . ltrim($path, '/');

            $isAdminPath = $normalizedPath === '/admin' || str_starts_with($normalizedPath, '/admin/');
            $isLibraryAdminPath = str_starts_with($normalizedPath, '/admin/books/barcode-print')
                || str_starts_with($normalizedPath, '/admin/book-copies/')
                || str_starts_with($normalizedPath, '/admin/circulation/')
                || (str_starts_with($normalizedPath, '/admin/books/') && str_ends_with($normalizedPath, '/barcode-svg'));

            $allowed = true;
            if ($isAdminPath && ! $canAccessAdmin) {
                $allowed = false;
            } elseif ($isLibraryAdminPath && ! $user->hasAnyRole(['super_admin', 'staf_perpus'])) {
                $allowed = false;
            } elseif ($canAccessAdmin && ! $user->hasRole('siswa') && str_starts_with($normalizedPath, '/belajar/')) {
                // Cegah admin/guru terlempar ke rute siswa akibat prefetch / tautan beranda sebelumnya.
                $allowed = false;
            }

            if ($allowed) {
                return redirect()->to($intended);
            }
        }

        return redirect()->to($defaultUrl);
    }
}
