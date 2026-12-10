<?php

namespace App\Http\Controllers;

use App\Mail\RegistrationConfirmationMail;
use App\Models\PendingRegistration;
use App\Models\User;
use App\Rules\UniqueNickname;
use App\Support\NicknameNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

class MemberAuthController extends Controller
{
    public function sendRegistrationEmail(Request $request): RedirectResponse
    {
        $isDayUse = $this->isDayUse($request);
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'redirect' => ['nullable', 'string'],
        ], [
            'email.required' => 'メールアドレスを入力してください。',
            'email.email' => '正しい形式のメールアドレスを入力してください。',
            'email.max' => 'メールアドレスは255文字以内で入力してください。',
            'email.unique' => $isDayUse
                ? 'このメールアドレスは登録済みです。時間貸しログイン画面へ進んでください。'
                : 'このメールアドレスは既に登録されています。',
        ]);

        $token = Str::random(64);
        $pendingRegistration = PendingRegistration::updateOrCreate(
            ['email' => $validated['email']],
            [
                'token' => Hash::make($token),
                'expires_at' => now()->addHour(),
                'used_at' => null,
            ],
        );

        $registrationParameters = [
            'pendingRegistration' => $pendingRegistration->id,
            'token' => $token,
        ];
        if ($isDayUse && isset($validated['redirect'])) {
            $registrationParameters['redirect'] = $this->safeRedirect($validated['redirect'], $request);
        }

        Mail::to($validated['email'])->send(new RegistrationConfirmationMail(
            route($isDayUse ? 'dayuse.register.verify' : 'register.verify', $registrationParameters),
            $validated['email'],
        ));

        return back();
    }

    public function verifyRegistrationEmail(Request $request, PendingRegistration $pendingRegistration, string $token): RedirectResponse
    {
        $isDayUse = $this->isDayUse($request);
        $pendingRegistrationKey = $this->pendingRegistrationKey($request);

        if ($pendingRegistration->used_at || $pendingRegistration->expires_at->isPast() || ! Hash::check($token, $pendingRegistration->token)) {
            $request->session()->forget($pendingRegistrationKey);

            $parameters = ['expired' => 1];
            if ($isDayUse && $request->filled('redirect')) {
                $parameters['redirect'] = $this->safeRedirect($request->string('redirect')->toString(), $request);
            }

            return redirect()->route($isDayUse ? 'dayuse.register' : 'register', $parameters);
        }

        $request->session()->put($pendingRegistrationKey, $pendingRegistration->id);

        $parameters = [];
        if ($isDayUse && $request->filled('redirect')) {
            $parameters['redirect'] = $this->safeRedirect($request->string('redirect')->toString(), $request);
        }

        return redirect()->route($isDayUse ? 'dayuse.register' : 'register', $parameters);
    }

    public function register(Request $request): RedirectResponse
    {
        $isDayUse = $this->isDayUse($request);
        $request->merge([
            'nickname' => NicknameNormalizer::normalizeInput($request->input('nickname')),
        ]);

        $rules = [
            'nickname' => ['required', 'string', 'max:100', new UniqueNickname],
            'password' => [
                'required',
                'confirmed',
                Password::min(8)->mixedCase()->numbers()->symbols()->rules([
                    'regex:/[A-Z]/',
                    'regex:/[a-z]/',
                    'regex:/[0-9]/',
                    'regex:/[\p{P}\p{S}]/u',
                ]),
            ],
            'phone' => ['required', 'string', 'max:20'],
            'prefecture' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:50'],
            'birthDate' => ['nullable', 'date'],
            'hasPet' => ['required', 'in:no,none,small,small1,small2,large,large1,large2'],
            'petBreed' => ['nullable', 'string', 'max:100'],
            'petBreed2' => ['nullable', 'string', 'max:100'],
            'hasFamily' => ['nullable', 'in:individual,friends,couple,married,family'],
            'familyBirthYears' => ['nullable', 'array'],
            'familyBirthYears.*' => ['nullable', 'digits:4'],
            'concerns' => ['nullable', 'string'],
            'howFound' => ['nullable', 'string', 'max:255'],
            'expectations' => ['nullable', 'string'],
            'redirect' => ['nullable', 'string'],
        ];
        $messages = [
            'nickname.required' => 'ニックネームを入力してください。',
            'nickname.string' => 'ニックネームは文字で入力してください。',
            'nickname.max' => 'ニックネームは100文字以内で入力してください。',
            'password.required' => 'パスワードを入力してください。',
            'password.confirmed' => 'パスワードが一致しません。',
            'password.min' => 'パスワードは8文字以上で入力してください。',
            'password.mixed' => 'パスワードには大文字と小文字の英字を含めてください。',
            'password.numbers' => 'パスワードには数字を含めてください。',
            'password.symbols' => 'パスワードには記号を含めてください。',
            'password.regex' => 'パスワードには大文字・小文字の英字、数字、記号を含めてください。',
            'phone.required' => '電話番号を入力してください。',
            'phone.max' => '電話番号は20文字以内で入力してください。',
            'prefecture.max' => '都道府県は20文字以内で入力してください。',
            'prefecture.string' => '都道府県を正しく入力してください。',
            'city.max' => '市区町村は50文字以内で入力してください。',
            'city.string' => '市区町村を正しく入力してください。',
            'birthDate.date' => '生年月日を正しい日付で入力してください。',
            'hasPet.required' => 'ペット情報を選択してください。',
            'hasPet.in' => 'ペット情報の選択内容が正しくありません。',
            'petBreed.max' => '犬種は100文字以内で入力してください。',
            'petBreed.string' => '犬種を正しく入力してください。',
            'petBreed2.max' => '2頭目の犬種は100文字以内で入力してください。',
            'petBreed2.string' => '2頭目の犬種を正しく入力してください。',
            'hasFamily.in' => '利用形態の選択内容が正しくありません。',
            'familyBirthYears.array' => '家族の生まれ年を正しく入力してください。',
            'familyBirthYears.*.digits' => '家族の生まれ年は4桁で入力してください。',
            'howFound.max' => '知ったきっかけは255文字以内で入力してください。',
            'howFound.string' => '知ったきっかけを正しく入力してください。',
            'concerns.string' => '利用時の懸念を正しく入力してください。',
            'expectations.string' => '期待事項を正しく入力してください。',
        ];
        if ($isDayUse) {
            $rules['privacyAccepted'] = ['accepted'];
            $messages['privacyAccepted.accepted'] = '個人情報の取り扱いに同意してください。';
        }

        $validated = $request->validate($rules, $messages);

        $pendingRegistration = PendingRegistration::query()
            ->whereKey($request->session()->get($this->pendingRegistrationKey($request)))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $pendingRegistration) {
            return back()->withErrors([
                'email' => '確認メールの有効期限が切れています。再度仮登録してください。',
            ]);
        }

        $petType = match ($validated['hasPet']) {
            'no' => 'none',
            'small' => 'small1',
            'large' => 'large1',
            default => $validated['hasPet'],
        };

        $user = DB::transaction(function () use ($validated, $petType, $pendingRegistration) {
            $used = PendingRegistration::query()
                ->whereKey($pendingRegistration->id)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->update(['used_at' => now()]);

            if ($used !== 1) {
                abort(422, '確認メールの有効期限が切れています。再度仮登録してください。');
            }

            $familyBirthYears = array_values(array_filter($validated['familyBirthYears'] ?? []));

            return User::create([
                'name' => $validated['nickname'],
                'nickname' => $validated['nickname'],
                'email' => $pendingRegistration->email,
                'password' => $validated['password'],
                'phone' => $validated['phone'],
                'prefecture' => $validated['prefecture'] ?? null,
                'city' => $validated['city'] ?? null,
                'birth_date' => $validated['birthDate'] ?? null,
                'has_pet' => $petType,
                'pet_breed' => $validated['petBreed'] ?? null,
                'pet_breed2' => $validated['petBreed2'] ?? null,
                'family_type' => $validated['hasFamily'] ?? null,
                'family_birth_years' => $familyBirthYears,
                'concerns' => $validated['concerns'] ?? null,
                'how_found' => $validated['howFound'] ?? null,
                'expectations' => $validated['expectations'] ?? null,
                'status' => 'active',
                'last_login_at' => now(),
            ]);
        });

        Auth::guard($this->guardName($request))->login($user);
        $request->session()->regenerate();
        Inertia::clearHistory();
        $request->session()->forget($this->pendingRegistrationKey($request));

        return $this->isDayUse($request)
            ? redirect()->to($this->safeRedirect(
                $validated['redirect'] ?? '/dayuse/mypage',
                $request,
            ))->with('message', '会員登録が完了しました。')
            : back()->with('message', '会員登録が完了しました。');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'redirect' => ['nullable', 'string'],
        ], [
            'email.required' => 'メールアドレスを入力してください。',
            'email.email' => '正しい形式のメールアドレスを入力してください。',
            'password.required' => 'パスワードを入力してください。',
            'password.string' => 'パスワードは文字で入力してください。',
        ]);

        $guard = Auth::guard($this->guardName($request));

        if (! $guard->attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
            'status' => 'active',
        ])) {
            return back()->withErrors([
                'email' => 'メールアドレスまたはパスワードが正しくありません。',
            ])->onlyInput('email');
        }

        $request->session()->regenerate();
        Inertia::clearHistory();
        $guard->user()->forceFill(['last_login_at' => now()])->save();

        return redirect()->to($this->safeRedirect(
            $credentials['redirect'] ?? ($this->isDayUse($request) ? '/dayuse/mypage' : '/mypage'),
            $request,
        ));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard($this->guardName($request))->logout();
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return redirect($this->isDayUse($request) ? '/dayuse' : '/');
    }

    private function safeRedirect(string $redirect, Request $request): string
    {
        $fallback = $this->isDayUse($request) ? '/dayuse/mypage' : '/mypage';

        if (! str_starts_with($redirect, '/') || str_starts_with($redirect, '//')) {
            return $fallback;
        }

        if ($this->isDayUse($request)
            && $redirect !== '/dayuse'
            && ! str_starts_with($redirect, '/dayuse/')) {
            return $fallback;
        }

        return $redirect;
    }

    private function isDayUse(Request $request): bool
    {
        return $request->routeIs('dayuse.*');
    }

    private function guardName(Request $request): string
    {
        return $this->isDayUse($request) ? 'dayuse' : 'web';
    }

    private function pendingRegistrationKey(Request $request): string
    {
        return $this->isDayUse($request)
            ? 'dayuse_pending_registration_id'
            : 'pending_registration_id';
    }
}
