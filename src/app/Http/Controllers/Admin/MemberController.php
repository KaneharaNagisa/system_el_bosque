<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\UniqueNickname;
use App\Support\NicknameNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MemberController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'registered_from' => ['nullable', 'date_format:Y-m-d'],
            'registered_to' => ['nullable', 'date_format:Y-m-d'],
            'member_id' => ['nullable', 'integer', 'exists:users,id'],
        ], [
            'registered_from.date_format' => '登録開始日はY-m-d形式で入力してください。',
            'registered_to.date_format' => '登録終了日はY-m-d形式で入力してください。',
            'member_id.integer' => '会員IDは整数で入力してください。',
            'member_id.exists' => '指定された会員IDは存在しません。',
        ]);

        $members = User::query()
            ->select([
                'id',
                'nickname',
                'email',
                'phone',
                'prefecture',
                'city',
                'line_id',
                'birth_date',
                'has_pet',
                'pet_breed',
                'pet_breed2',
                'family_type',
                'family_birth_years',
                'concerns',
                'how_found',
                'expectations',
                'created_at',
                'last_login_at',
                'status',
            ])
            ->withCount([
                'reservations as lodging_usage_count' => fn ($query) => $query
                    ->where('status', 'confirmed'),
                'dayUseReservations as day_use_usage_count' => fn ($query) => $query
                    ->whereIn('status', ['confirmed', 'noshow']),
            ])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn($u) => [
                'id'            => 'MBR-' . str_pad($u->id, 3, '0', STR_PAD_LEFT),
                'dbId'          => $u->id,
                'nickname'      => $u->nickname ?? '',
                'email'         => $u->email,
                'phone'         => $u->phone,
                'prefecture'    => $u->prefecture ?? '',
                'city'          => $u->city ?? '',
                'lineId'        => $u->line_id ?? '',
                'birthDate'     => $u->birth_date?->format('Y-m-d'),
                'hasPet'        => $u->has_pet ?? 'none',
                'petBreed'      => $u->pet_breed,
                'petBreed2'     => $u->pet_breed2,
                'hasFamily'     => $u->family_type,
                'familyBirthYears' => $u->family_birth_years ?? [],
                'concerns'      => $u->concerns,
                'howFound'      => $u->how_found,
                'expectations'  => $u->expectations,
                'registeredAt'  => $u->created_at->format('Y-m-d'),
                'lastLoginAt'   => $u->last_login_at?->format('Y-m-d'),
                'status'        => $u->status ?? 'active',
                'lodgingUsageCount' => (int) $u->lodging_usage_count,
                'dayUseUsageCount' => (int) $u->day_use_usage_count,
            ]);

        return Inertia::render('Admin/Members', [
            'members' => $members,
            'filters' => [
                'registeredFrom' => $filters['registered_from'] ?? '',
                'registeredTo' => $filters['registered_to'] ?? '',
            ],
            'selectedMemberId' => isset($filters['member_id'])
                ? (int) $filters['member_id']
                : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'nickname' => NicknameNormalizer::normalizeInput($request->input('nickname')),
        ]);

        $validated = $request->validate([
            'nickname'       => ['required', 'string', 'max:100', new UniqueNickname],
            'email'          => ['required', 'email', Rule::unique('users', 'email')],
            'password'       => [
                'required',
                'confirmed',
                Password::min(8)->mixedCase()->numbers()->symbols()->rules([
                    'regex:/[A-Z]/',
                    'regex:/[a-z]/',
                    'regex:/[0-9]/',
                    'regex:/[\p{P}\p{S}]/u',
                ]),
            ],
            'phone'          => ['required', 'string', 'max:20'],
            'address'        => ['nullable', 'string', 'max:255'],
            'prefecture'     => ['nullable', 'string', 'max:20'],
            'city'           => ['nullable', 'string', 'max:50'],
            'line_id'        => ['nullable', 'string', 'max:100'],
            'birth_date'     => ['nullable', 'date'],
            'has_pet'        => ['nullable', 'in:none,small1,small2,large1,large2'],
            'pet_breed'      => ['nullable', 'string', 'max:100'],
            'pet_breed2'     => ['nullable', 'string', 'max:100'],
            'family_type'    => ['nullable', 'in:individual,friends,couple,married,family'],
            'family_birth_years' => ['nullable', 'array'],
            'family_birth_years.*' => ['nullable', 'digits:4'],
            'concerns'       => ['nullable', 'string'],
            'how_found'      => ['nullable', 'string', 'max:255'],
            'expectations'   => ['nullable', 'string'],
            'status'         => ['nullable', 'in:active,withdrawn'],
            'lodging_usage_count' => ['nullable', 'integer', 'min:0'],
            'day_use_usage_count' => ['nullable', 'integer', 'min:0'],
        ], [
            'nickname.required' => 'ニックネームを入力してください。',
            'nickname.string' => 'ニックネームは文字で入力してください。',
            'nickname.max' => 'ニックネームは100文字以内で入力してください。',
            'nickname.unique' => 'このニックネームは既に登録されています。',
            'email.required' => 'メールアドレスを入力してください。',
            'email.email' => 'メールアドレスは有効な形式で入力してください。',
            'email.unique' => 'このメールアドレスは既に登録されています。',
            'password.required' => 'パスワードを入力してください。',
            'password.confirmed' => 'パスワードが一致しません。',
            'password.min' => 'パスワードは8文字以上で入力してください。',
            'password.mixed' => 'パスワードには大文字と小文字の英字を含めてください。',
            'password.numbers' => 'パスワードには数字を含めてください。',
            'password.symbols' => 'パスワードには記号を含めてください。',
            'password.regex' => 'パスワードには大文字・小文字の英字、数字、記号を含めてください。',
            'phone.required' => '電話番号を入力してください。',
            'phone.string' => '電話番号は文字で入力してください。',
            'phone.max' => '電話番号は20文字以内で入力してください。',
            'address.string' => '住所は文字で入力してください。',
            'address.max' => '住所は255文字以内で入力してください。',
            'prefecture.string' => '都道府県は文字で入力してください。',
            'prefecture.max' => '都道府県は20文字以内で入力してください。',
            'city.string' => '市区町村は文字で入力してください。',
            'city.max' => '市区町村は50文字以内で入力してください。',
            'line_id.string' => 'LINE IDは文字で入力してください。',
            'line_id.max' => 'LINE IDは100文字以内で入力してください。',
            'birth_date.date' => '生年月日は有効な日付を入力してください。',
            'has_pet.in' => 'ペット情報の選択内容が正しくありません。',
            'pet_breed.string' => '犬種は文字で入力してください。',
            'pet_breed.max' => '犬種は100文字以内で入力してください。',
            'pet_breed2.string' => '2頭目の犬種は文字で入力してください。',
            'pet_breed2.max' => '2頭目の犬種は100文字以内で入力してください。',
            'family_type.in' => '利用形態の選択内容が正しくありません。',
            'family_birth_years.array' => '家族の生まれ年を正しく入力してください。',
            'family_birth_years.*.digits' => '家族の生まれ年は4桁で入力してください。',
            'concerns.string' => '利用時の懸念を正しく入力してください。',
            'how_found.string' => '知ったきっかけを正しく入力してください。',
            'how_found.max' => '知ったきっかけは255文字以内で入力してください。',
            'expectations.string' => '期待事項を正しく入力してください。',
            'status.in' => 'ステータスの選択内容が正しくありません。',
            'lodging_usage_count.integer' => '一棟貸し利用回数は整数で入力してください。',
            'lodging_usage_count.min' => '一棟貸し利用回数は0以上で入力してください。',
            'day_use_usage_count.integer' => '時間貸し利用回数は整数で入力してください。',
            'day_use_usage_count.min' => '時間貸し利用回数は0以上で入力してください。',
        ]);

        $validated['name']     = $validated['nickname'];
        $validated['password'] = Hash::make($validated['password']);
        $validated['status']   = $validated['status'] ?? 'active';

        User::create($validated);

        return back()->with('message', '会員を登録しました');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $request->merge([
            'nickname' => NicknameNormalizer::normalizeInput($request->input('nickname')),
        ]);

        $validated = $request->validate([
            'nickname'       => ['required', 'string', 'max:100', new UniqueNickname($id)],
            'email'          => ['required', 'email', Rule::unique('users', 'email')->ignore($id)],
            'phone'          => ['required', 'string', 'max:20'],
            'prefecture'     => ['nullable', 'string', 'max:20'],
            'city'           => ['nullable', 'string', 'max:50'],
            'line_id'        => ['nullable', 'string', 'max:100'],
            'birth_date'     => ['nullable', 'date'],
            'has_pet'        => ['required', 'in:none,small1,small2,large1,large2'],
            'pet_breed'      => ['nullable', 'string', 'max:100'],
            'pet_breed2'     => ['nullable', 'string', 'max:100'],
            'family_type'    => ['nullable', 'in:individual,friends,couple,married,family'],
            'family_birth_years' => ['nullable', 'array'],
            'family_birth_years.*' => ['nullable', 'digits:4'],
            'concerns'       => ['nullable', 'string'],
            'how_found'      => ['nullable', 'string', 'max:255'],
            'expectations'   => ['nullable', 'string'],
            'status'         => ['required', 'in:active,withdrawn'],
            'lodging_usage_count' => ['required', 'integer', 'min:0'],
            'day_use_usage_count' => ['required', 'integer', 'min:0'],
        ], [
            'nickname.unique' => 'このニックネームは既に登録されています。',
            'email.unique' => 'このメールアドレスは既に登録されています。',
        ]);

        $validated['name'] = $validated['nickname'];
        User::findOrFail($id)->update($validated);

        return back()->with('message', '会員情報を更新しました');
    }

    public function updatePassword(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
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
        ]);

        User::findOrFail($id)->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('message', 'パスワードを変更しました');
    }

    public function destroy(int $id): RedirectResponse
    {
        User::findOrFail($id)->delete();

        return back()->with('message', '会員を削除しました');
    }
}
