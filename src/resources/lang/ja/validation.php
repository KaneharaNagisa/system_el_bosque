<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines contain the default error messages used by
    | the validator class. Some of these rules have multiple versions such
    | as the size rules. Feel free to tweak each of these messages here.
    |
    */

    'accepted'             => ':attributeを受け入れてください。',
    'accepted_if'          => ':otherが:valueの場合、:attributeを受け入れてください。',
    'active_url'           => ':attributeは有効なURLではありません。',
    'after'                => ':attributeは:dateより後の日付を入力してください。',
    'after_or_equal'       => ':attributeは:date以降の日付を入力してください。',
    'alpha'                => ':attributeは英字のみで入力してください。',
    'alpha_dash'           => ':attributeは英字、数字、ハイフンのみで入力してください。',
    'alpha_num'            => ':attributeは英字と数字のみで入力してください。',
    'array'                => ':attributeは配列で入力してください。',
    'before'               => ':attributeは:dateより前の日付を入力してください。',
    'before_or_equal'      => ':attributeは:date以前の日付を入力してください。',
    'between'              => [
        'numeric' => ':attributeは:minから:maxの間で入力してください。',
        'file'    => ':attributeは:min KBから:max KBの間で入力してください。',
        'string'  => ':attributeは:min文字から:max文字の間で入力してください。',
        'array'   => ':attributeは:minから:maxの間の要素を持つ配列を入力してください。',
    ],
    'boolean'              => ':attributeはtrueまたはfalseで入力してください。',
    'can'                  => ':attributeは許可されていない値です。',
    'confirmed'            => ':attributeと:attribute確認が一致しません。',
    'current_password'     => 'パスワードが正しくありません。',
    'date'                 => ':attributeは有効な日付ではありません。',
    'date_equals'          => ':attributeは:dateと等しい日付を入力してください。',
    'date_format'          => ':attributeは:format形式で入力してください。',
    'declined'             => ':attributeを辞退してください。',
    'declined_if'          => ':otherが:valueの場合、:attributeを辞退してください。',
    'different'            => ':attributeと:otherは異なっている必要があります。',
    'digits'               => ':attributeは:digitsケタで入力してください。',
    'digits_between'       => ':attributeは:minケタから:maxケタの間で入力してください。',
    'dimensions'           => ':attributeの画像サイズが無効です。',
    'distinct'             => ':attributeは重複する値を含んでいます。',
    'email'                => ':attributeは有効なメールアドレスを入力してください。',
    'ends_with'            => ':attributeは:valuesのいずれかで終わる必要があります。',
    'exists'               => '選択された:attributeは有効ではありません。',
    'file'                 => ':attributeはファイルで入力してください。',
    'filled'               => ':attributeは空にできません。',
    'gt'                   => [
        'numeric' => ':attributeは:valueより大きい値を入力してください。',
        'file'    => ':attributeは:value KBより大きいファイルを入力してください。',
        'string'  => ':attributeは:value文字より長い文字列を入力してください。',
        'array'   => ':attributeは:valueより多い要素を持つ配列を入力してください。',
    ],
    'gte'                  => [
        'numeric' => ':attributeは:value以上の値を入力してください。',
        'file'    => ':attributeは:value KB以上のファイルを入力してください。',
        'string'  => ':attributeは:value文字以上の文字列を入力してください。',
        'array'   => ':attributeは:value以上の要素を持つ配列を入力してください。',
    ],
    'image'                => ':attributeは画像ファイルで入力してください。',
    'in'                   => '選択された:attributeは有効ではありません。',
    'in_array'             => ':attributeは:otherに存在する必要があります。',
    'integer'              => ':attributeは整数で入力してください。',
    'ip'                   => ':attributeは有効なIPアドレスを入力してください。',
    'ipv4'                 => ':attributeは有効なIPv4アドレスを入力してください。',
    'ipv6'                 => ':attributeは有効なIPv6アドレスを入力してください。',
    'json'                 => ':attributeは有効なJSON文字列を入力してください。',
    'lt'                   => [
        'numeric' => ':attributeは:valueより小さい値を入力してください。',
        'file'    => ':attributeは:value KBより小さいファイルを入力してください。',
        'string'  => ':attributeは:value文字より短い文字列を入力してください。',
        'array'   => ':attributeは:valueより少ない要素を持つ配列を入力してください。',
    ],
    'lte'                  => [
        'numeric' => ':attributeは:value以下の値を入力してください。',
        'file'    => ':attributeは:value KB以下のファイルを入力してください。',
        'string'  => ':attributeは:value文字以下の文字列を入力してください。',
        'array'   => ':attributeは:value以下の要素を持つ配列を入力してください。',
    ],
    'max'                  => [
        'numeric' => ':attributeは:maxまでの値を入力してください。',
        'file'    => ':attributeは:max KBまでのファイルを入力してください。',
        'string'  => ':attributeは:max文字までで入力してください。',
        'array'   => ':attributeは:max個までの要素を入力してください。',
    ],
    'mimes'                => ':attributeは:valuesの形式で入力してください。',
    'mimetypes'            => ':attributeは:valuesの形式で入力してください。',
    'min'                  => [
        'numeric' => ':attributeは:min以上の値を入力してください。',
        'file'    => ':attributeは:min KB以上のファイルを入力してください。',
        'string'  => ':attributeは:min文字以上で入力してください。',
        'array'   => ':attributeは:min個以上の要素を入力してください。',
    ],
    'multiple_of'          => ':attributeは:valueの倍数で入力してください。',
    'not_in'               => '選択された:attributeは有効ではありません。',
    'not_regex'            => ':attributeの形式が無効です。',
    'numeric'              => ':attributeは数字で入力してください。',
    'password'             => 'パスワードが正しくありません。',
    'present'              => ':attributeが必要です。',
    'regex'                => ':attributeの形式が無効です。',
    'required'             => ':attributeを入力してください。',
    'required_array_keys'  => ':attributeは:valuesを含む必要があります。',
    'required_if'          => ':otherが:valueの場合、:attributeを入力してください。',
    'required_unless'      => ':otherが:valuesでない限り、:attributeを入力してください。',
    'required_with'        => ':valuesが入力されている場合、:attributeを入力してください。',
    'required_with_all'    => ':valuesが入力されている場合、:attributeを入力してください。',
    'required_without'     => ':valuesが入力されていない場合、:attributeを入力してください。',
    'required_without_all' => ':valuesが入力されていない場合、:attributeを入力してください。',
    'same'                 => ':attributeと:otherが一致する必要があります。',
    'size'                 => [
        'numeric' => ':attributeは:sizeで入力してください。',
        'file'    => ':attributeは:size KBで入力してください。',
        'string'  => ':attributeは:size文字で入力してください。',
        'array'   => ':attributeは:size個の要素を入力してください。',
    ],
    'starts_with'          => ':attributeは:valuesのいずれかで開始する必要があります。',
    'string'               => ':attributeは文字列で入力してください。',
    'timezone'             => ':attributeは有効なタイムゾーンを入力してください。',
    'unique'               => ':attributeは既に使用されています。',
    'uploaded'             => ':attributeのアップロードに失敗しました。',
    'url'                  => ':attributeは有効なURLを入力してください。',
    'ulid'                 => ':attributeは有効なULIDを入力してください。',
    'uuid'                 => ':attributeは有効なUUIDを入力してください。',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Here you may specify custom validation messages for attributes using the
    | convention "attribute.rule" to name the lines. This makes it quick to
    | specify a specific custom language line for a given attribute rule.
    |
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'custom-message',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | The following language lines are used to swap our attribute placeholders
    | with something more reader friendly such as "E-Mail Address" instead
    | of "email". This simply helps us make our error messages a little
    | cleaner.
    |
    */

    'attributes' => [
        'name'                  => '名前',
        'email'                 => 'メールアドレス',
        'password'              => 'パスワード',
        'password_confirmation' => 'パスワード（確認）',
        'phone'                 => '電話番号',
        'checkin'               => 'チェックイン',
        'checkout'              => 'チェックアウト',
        'guests'                => 'ゲスト数',
        'pets'                  => 'ペット',
        'petDetail'             => 'ペット詳細',
        'supportPlan'           => 'サポートプラン',
        'experiences'           => '体験',
        'message'               => 'メッセージ',
        'plan'                  => 'プラン',
        'termsAccepted'         => '利用規約',
        'privacyAccepted'       => '個人情報の取り扱い',
    ],

];
