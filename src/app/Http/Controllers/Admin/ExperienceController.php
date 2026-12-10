<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Experience;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExperienceController extends Controller
{
    public function index(): Response
    {
        $experiences = Experience::orderBy('sort_order')
            ->get()
            ->map(fn($e) => [
                'id'                  => 'EXP-' . str_pad($e->id, 3, '0', STR_PAD_LEFT),
                'dbId'                => $e->id,
                'name'                => $e->name,
                'description'         => $e->description,
                'price'               => $e->price,
                'priceNote'           => $e->price_note,
                'pricingType'         => $e->pricing_type ?? 'per_group',
                'duration'            => $e->duration,
                'recommendedPeople'   => $e->recommended_people,
                'season'              => $e->season,
                'seasonTag'           => $e->season_tag,
                'period'              => $e->period,
                'periodStart'         => $e->period_start,
                'periodEnd'           => $e->period_end,
                'requiresReservation' => $e->requires_reservation,
                'points'              => $e->points ?? [],
                'notes'               => $e->notes,
                'image'               => $e->image,
                'popularity'          => $e->popularity,
                'isActive'            => $e->is_active,
                'createdAt'           => $e->created_at->format('Y-m-d'),
            ]);

        return Inertia::render('Admin/Experiences', compact('experiences'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate($this->rules(), $this->messages());
        Experience::create($this->mapInput($validated));

        return back()->with('message', '体験オプションを作成しました');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate($this->rules(), $this->messages());
        Experience::findOrFail($id)->update($this->mapInput($validated));

        return back()->with('message', '体験オプションを更新しました');
    }

    public function destroy(int $id): RedirectResponse
    {
        Experience::findOrFail($id)->delete();

        return back()->with('message', '体験オプションを削除しました');
    }

    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate(['image' => ['required', 'image', 'max:10240']], [
            'image.required' => '画像を選択してください。',
            'image.image' => '画像は有効な画像ファイルを選択してください。',
            'image.max' => '画像は10MB以下を選択してください。',
        ]);
        $path = $request->file('image')->store('experiences', 'public');

        return response()->json(['url' => '/storage/' . $path]);
    }

    private function rules(): array
    {
        return [
            'name'                 => ['required', 'string', 'max:255'],
            'description'          => ['required', 'string'],
            'price'                => ['required', 'integer', 'min:0'],
            'priceNote'            => ['required', 'string', 'max:255'],
            'pricingType'          => ['required', 'string', 'in:per_person,per_group'],
            'duration'             => ['nullable', 'string'],
            'recommendedPeople'    => ['nullable', 'string'],
            'season'               => ['nullable', 'string'],
            'seasonTag'            => ['nullable', 'string'],
            'period'               => ['nullable', 'string'],
            'periodStart'          => ['nullable', 'regex:/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', 'required_unless:seasonTag,通年'],
            'periodEnd'            => ['nullable', 'regex:/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', 'required_unless:seasonTag,通年'],
            'requiresReservation'  => ['boolean'],
            'points'               => ['nullable', 'array'],
            'notes'                => ['nullable', 'string'],
            'image'                => ['nullable', 'string'],
            'isActive'             => ['boolean'],
        ];
    }

    private function messages(): array
    {
        return [
            'name.required' => '体験名を入力してください。',
            'name.string' => '体験名は文字で入力してください。',
            'name.max' => '体験名は255文字以内で入力してください。',
            'description.required' => '説明を入力してください。',
            'description.string' => '説明は文字で入力してください。',
            'price.required' => '価格を入力してください。',
            'price.integer' => '価格は整数で入力してください。',
            'price.min' => '価格は0以上を入力してください。',
            'priceNote.required' => '価格備考を入力してください。',
            'priceNote.string' => '価格備考は文字で入力してください。',
            'priceNote.max' => '価格備考は255文字以内で入力してください。',
            'pricingType.required' => '料金タイプを選択してください。',
            'pricingType.in' => '料金タイプの選択内容が正しくありません。',
            'periodStart.regex' => '開始日は MM-DD 形式で入力してください。',
            'periodStart.required_unless' => '通年でない場合、開始日を入力してください。',
            'periodEnd.regex' => '終了日は MM-DD 形式で入力してください。',
            'periodEnd.required_unless' => '通年でない場合、終了日を入力してください。',
            'requiresReservation.boolean' => '予約要否の値が正しくありません。',
            'points.array' => 'ポイントは配列である必要があります。',
            'isActive.boolean' => '公開状況の値が正しくありません。',
        ];
    }

    private function mapInput(array $data): array
    {
        return [
            'name'                 => $data['name'],
            'description'          => $data['description'],
            'price'                => $data['price'],
            'price_note'           => $data['priceNote'],
            'pricing_type'         => $data['pricingType'] ?? 'per_group',
            'duration'             => $data['duration'] ?? null,
            'recommended_people'   => $data['recommendedPeople'] ?? null,
            'season'               => $data['season'] ?? null,
            'season_tag'           => $data['seasonTag'] ?? null,
            'period'               => $data['period'] ?? null,
            'period_start'         => ($data['seasonTag'] ?? '通年') !== '通年' ? ($data['periodStart'] ?? null) : null,
            'period_end'           => ($data['seasonTag'] ?? '通年') !== '通年' ? ($data['periodEnd'] ?? null) : null,
            'requires_reservation' => $data['requiresReservation'] ?? false,
            'points'               => $data['points'] ?? [],
            'notes'                => $data['notes'] ?? null,
            'image'                => $data['image'] ?? null,
            'is_active'            => $data['isActive'] ?? true,
        ];
    }
}
