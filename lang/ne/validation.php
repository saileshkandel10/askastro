<?php

// Common rules localized for ASK ASTRO; rarer rules keep the English
// framework wording until translated (placeholders preserved).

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

    'accepted' => '\':attribute स्वीकार गर्नुपर्छ।',
    'accepted_if' => 'The :attribute field must be accepted when :other is :value.',
    'active_url' => '\':attribute मान्य URL होइन।',
    'after' => '\':attribute :date पछिको मिति हुनुपर्छ।',
    'after_or_equal' => 'The :attribute field must be a date after or equal to :date.',
    'alpha' => '\':attribute मा अक्षर मात्र हुनुपर्छ।',
    'alpha_dash' => 'The :attribute field must only contain letters, numbers, dashes, and underscores.',
    'alpha_num' => '\':attribute मा अक्षर र अंक मात्र हुनुपर्छ।',
    'any_of' => 'The :attribute field is invalid.',
    'array' => '\':attribute एरे हुनुपर्छ।',
    'array_keys' => 'The :attribute field must only contain the following keys: :values.',
    'ascii' => 'The :attribute field must only contain single-byte alphanumeric characters and symbols.',
    'base64' => 'The :attribute field must be a valid Base64 string.',
    'before' => '\':attribute :date अघिको मिति हुनुपर्छ।',
    'before_or_equal' => 'The :attribute field must be a date before or equal to :date.',
    'between' => [
        'numeric' => '\':attribute :min र :max बीच हुनुपर्छ।',
        'file' => '\':attribute :min र :max किलोवाइट बीच हुनुपर्छ।',
        'string' => '\':attribute :min र :max अक्षर बीच हुनुपर्छ।',
        'array' => '\':attribute मा :min र :max वस्तु हुनुपर्छ।',
    ],
    'boolean' => '\':attribute क्षेत्र सत्य वा असत्य हुनुपर्छ।',
    'can' => 'The :attribute field contains an unauthorized value.',
    'confirmed' => '\':attribute पुष्टि मेल खाँदैन।',
    'contains' => 'The :attribute field is missing a required value.',
    'current_password' => 'पासवर्ड गलत छ।',
    'date' => '\':attribute मान्य मिति होइन।',
    'date_equals' => 'The :attribute field must be a date equal to :date.',
    'date_format' => 'The :attribute field must match the format :format.',
    'decimal' => 'The :attribute field must have :decimal decimal places.',
    'declined' => 'The :attribute field must be declined.',
    'declined_if' => 'The :attribute field must be declined when :other is :value.',
    'different' => 'The :attribute field and :other must be different.',
    'digits' => '\':attribute :digits अंकको हुनुपर्छ।',
    'digits_between' => 'The :attribute field must be between :min and :max digits.',
    'dimensions' => 'The :attribute field has invalid image dimensions.',
    'distinct' => '\':attribute क्षेत्रमा दोहोरिएको मान छ।',
    'doesnt_contain' => 'The :attribute field must not contain any of the following: :values.',
    'doesnt_end_with' => 'The :attribute field must not end with one of the following: :values.',
    'doesnt_start_with' => 'The :attribute field must not start with one of the following: :values.',
    'email' => '\':attribute मान्य इमेल ठेगाना हुनुपर्छ।',
    'encoding' => 'The :attribute field must be encoded in :encoding.',
    'ends_with' => 'The :attribute field must end with one of the following: :values.',
    'enum' => 'The selected :attribute is invalid.',
    'exists' => 'छानिएको :attribute अमान्य छ।',
    'extensions' => '\':attribute मा यी एक्सटेन्सनमध्ये एक हुनुपर्छ: :values।',
    'file' => 'The :attribute field must be a file.',
    'filled' => '\':attribute क्षेत्रमा मान हुनुपर्छ।',
    'gt' => [
        'array' => 'The :attribute field must have more than :value items.',
        'file' => 'The :attribute field must be greater than :value kilobytes.',
        'numeric' => 'The :attribute field must be greater than :value.',
        'string' => 'The :attribute field must be greater than :value characters.',
    ],
    'gte' => [
        'array' => 'The :attribute field must have :value items or more.',
        'file' => 'The :attribute field must be greater than or equal to :value kilobytes.',
        'numeric' => 'The :attribute field must be greater than or equal to :value.',
        'string' => 'The :attribute field must be greater than or equal to :value characters.',
    ],
    'hex_color' => '\':attribute मान्य हेक्स रङ हुनुपर्छ।',
    'image' => '\':attribute छवि हुनुपर्छ।',
    'in' => 'छानिएको :attribute अमान्य छ।',
    'in_array' => 'The :attribute field must exist in :other.',
    'in_array_keys' => 'The :attribute field must contain at least one of the following keys: :values.',
    'integer' => '\':attribute पूर्णांक हुनुपर्छ।',
    'ip' => 'The :attribute field must be a valid IP address.',
    'ipv4' => 'The :attribute field must be a valid IPv4 address.',
    'ipv6' => 'The :attribute field must be a valid IPv6 address.',
    'json' => '\':attribute मान्य JSON स्ट्रिङ हुनुपर्छ।',
    'list' => 'The :attribute field must be a list.',
    'lowercase' => 'The :attribute field must be lowercase.',
    'lt' => [
        'array' => 'The :attribute field must have less than :value items.',
        'file' => 'The :attribute field must be less than :value kilobytes.',
        'numeric' => 'The :attribute field must be less than :value.',
        'string' => 'The :attribute field must be less than :value characters.',
    ],
    'lte' => [
        'array' => 'The :attribute field must not have more than :value items.',
        'file' => 'The :attribute field must be less than or equal to :value kilobytes.',
        'numeric' => 'The :attribute field must be less than or equal to :value.',
        'string' => 'The :attribute field must be less than or equal to :value characters.',
    ],
    'mac_address' => 'The :attribute field must be a valid MAC address.',
    'max' => [
        'numeric' => '\':attribute बढीमा :max हुनुपर्छ।',
        'file' => '\':attribute बढीमा :max किलोवाइट हुनुपर्छ।',
        'string' => '\':attribute बढीमा :max अक्षर हुनुपर्छ।',
        'array' => '\':attribute मा बढीमा :max वस्तु हुनुपर्छ।',
    ],
    'max_digits' => 'The :attribute field must not have more than :max digits.',
    'mimes' => '\':attribute प्रकारको फाइल हुनुपर्छ: :values।',
    'mimetypes' => '\':attribute प्रकारको फाइल हुनुपर्छ: :values।',
    'min' => [
        'numeric' => '\':attribute कम्तीमा :min हुनुपर्छ।',
        'file' => '\':attribute कम्तीमा :min किलोवाइट हुनुपर्छ।',
        'string' => '\':attribute कम्तीमा :min अक्षर हुनुपर्छ।',
        'array' => '\':attribute मा कम्तीमा :min वस्तु हुनुपर्छ।',
    ],
    'min_digits' => 'The :attribute field must have at least :min digits.',
    'missing' => 'The :attribute field must be missing.',
    'missing_if' => 'The :attribute field must be missing when :other is :value.',
    'missing_unless' => 'The :attribute field must be missing unless :other is :value.',
    'missing_with' => 'The :attribute field must be missing when :values is present.',
    'missing_with_all' => 'The :attribute field must be missing when :values are present.',
    'multiple_of' => 'The :attribute field must be a multiple of :value.',
    'not_in' => 'The selected :attribute is invalid.',
    'not_regex' => 'The :attribute field format is invalid.',
    'numeric' => 'The :attribute field must be a number.',
    'password' => [
        'letters' => 'पासवर्डमा कम्तीमा एउटा अक्षर हुनुपर्छ।',
        'mixed' => 'पासवर्डमा ठूला र साना दुवै अक्षर हुनुपर्छ।',
        'numbers' => 'पासवर्डमा कम्तीमा एउटा अंक हुनुपर्छ।',
        'symbols' => 'पासवर्डमा कम्तीमा एउटा चिन्ह हुनुपर्छ।',
        'uncompromised' => 'दिइएको पासवर्ड डाटा चुहावटमा देखिएको छ। कृपया अर्को पासवर्ड छान्नुहोस्।',
    ],
    'present' => '\':attribute क्षेत्र उपस्थित हुनुपर्छ।',
    'present_if' => 'The :attribute field must be present when :other is :value.',
    'present_unless' => 'The :attribute field must be present unless :other is :value.',
    'present_with' => 'The :attribute field must be present when :values is present.',
    'present_with_all' => 'The :attribute field must be present when :values are present.',
    'prohibited' => 'The :attribute field is prohibited.',
    'prohibited_if' => 'The :attribute field is prohibited when :other is :value.',
    'prohibited_if_accepted' => 'The :attribute field is prohibited when :other is accepted.',
    'prohibited_if_declined' => 'The :attribute field is prohibited when :other is declined.',
    'prohibited_unless' => 'The :attribute field is prohibited unless :other is in :values.',
    'prohibits' => 'The :attribute field prohibits :other from being present.',
    'regex' => 'The :attribute field format is invalid.',
    'required' => '\':attribute क्षेत्र आवश्यक छ।',
    'required_array_keys' => 'The :attribute field must contain entries for: :values.',
    'required_if' => '\':other :value हुँदा :attribute क्षेत्र आवश्यक छ।',
    'required_if_accepted' => 'The :attribute field is required when :other is accepted.',
    'required_if_declined' => 'The :attribute field is required when :other is declined.',
    'required_unless' => 'The :attribute field is required unless :other is in :values.',
    'required_with' => 'The :attribute field is required when :values is present.',
    'required_with_all' => 'The :attribute field is required when :values are present.',
    'required_without' => 'The :attribute field is required when :values is not present.',
    'required_without_all' => 'The :attribute field is required when none of :values are present.',
    'same' => '\':attribute र :other मेल खानुपर्छ।',
    'size' => [
        'numeric' => '\':attribute :size हुनुपर्छ।',
        'file' => '\':attribute :size किलोवाइट हुनुपर्छ।',
        'string' => '\':attribute :size अक्षर हुनुपर्छ।',
        'array' => '\':attribute मा :size वस्तु हुनुपर्छ।',
    ],
    'starts_with' => 'The :attribute field must start with one of the following: :values.',
    'string' => 'The :attribute field must be a string.',
    'timezone' => '\':attribute मान्य समय क्षेत्र हुनुपर्छ।',
    'unique' => '\':attribute पहिल्यै प्रयोगमा छ।',
    'uploaded' => '\':attribute अपलोड गर्न असफल भयो।',
    'uppercase' => 'The :attribute field must be uppercase.',
    'url' => '\':attribute मान्य URL हुनुपर्छ।',
    'ulid' => 'The :attribute field must be a valid ULID.',
    'uuid' => 'The :attribute field must be a valid UUID.',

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
    | The following language lines are used to swap our attribute placeholder
    | with something more reader friendly such as "E-Mail Address" instead
    | of "email". This simply helps us make our message more expressive.
    |
    */

    'attributes' => [
        'name' => 'नाम',
        'email' => 'इमेल ठेगाना',
        'password' => 'पासवर्ड',
        'password_confirmation' => 'पासवर्ड पुष्टि',
        'phone' => 'फोन नम्बर',
        'code' => 'कोड',
        'terms' => 'सर्तहरू',
        'locale' => 'भाषा',
        'timezone' => 'समय क्षेत्र',
        'avatar' => 'अवतार',
        'current_password' => 'हालको पासवर्ड',
        'new_password' => 'नयाँ पासवर्ड',
        'city' => 'सहर',
        'line1' => 'ठेगाना',
        'country_id' => 'देश',
        'settings' => 'सेटिङहरू',
        'value' => 'मान',
        'key' => 'कुञ्जी',
    ],

];
