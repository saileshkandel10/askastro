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

    'accepted' => '\':attribute स्वीकार किया जाना चाहिए।',
    'accepted_if' => 'The :attribute field must be accepted when :other is :value.',
    'active_url' => '\':attribute मान्य URL नहीं है।',
    'after' => '\':attribute :date के बाद की तिथि होनी चाहिए।',
    'after_or_equal' => 'The :attribute field must be a date after or equal to :date.',
    'alpha' => '\':attribute में केवल अक्षर होने चाहिए।',
    'alpha_dash' => 'The :attribute field must only contain letters, numbers, dashes, and underscores.',
    'alpha_num' => '\':attribute में केवल अक्षर और अंक होने चाहिए।',
    'any_of' => 'The :attribute field is invalid.',
    'array' => '\':attribute ऐरे होना चाहिए।',
    'array_keys' => 'The :attribute field must only contain the following keys: :values.',
    'ascii' => 'The :attribute field must only contain single-byte alphanumeric characters and symbols.',
    'base64' => 'The :attribute field must be a valid Base64 string.',
    'before' => '\':attribute :date से पहले की तिथि होनी चाहिए।',
    'before_or_equal' => 'The :attribute field must be a date before or equal to :date.',
    'between' => [
        'numeric' => '\':attribute :min और :max के बीच होना चाहिए।',
        'file' => '\':attribute :min और :max किलोबाइट के बीच होना चाहिए।',
        'string' => '\':attribute :min और :max अक्षरों के बीच होना चाहिए।',
        'array' => '\':attribute में :min और :max आइटम होने चाहिए।',
    ],
    'boolean' => '\':attribute फ़ील्ड सही या गलत होना चाहिए।',
    'can' => 'The :attribute field contains an unauthorized value.',
    'confirmed' => '\':attribute पुष्टि मेल नहीं खाती।',
    'contains' => 'The :attribute field is missing a required value.',
    'current_password' => 'पासवर्ड गलत है।',
    'date' => '\':attribute मान्य तिथि नहीं है।',
    'date_equals' => 'The :attribute field must be a date equal to :date.',
    'date_format' => 'The :attribute field must match the format :format.',
    'decimal' => 'The :attribute field must have :decimal decimal places.',
    'declined' => 'The :attribute field must be declined.',
    'declined_if' => 'The :attribute field must be declined when :other is :value.',
    'different' => 'The :attribute field and :other must be different.',
    'digits' => '\':attribute :digits अंकों का होना चाहिए।',
    'digits_between' => 'The :attribute field must be between :min and :max digits.',
    'dimensions' => 'The :attribute field has invalid image dimensions.',
    'distinct' => '\':attribute फ़ील्ड में दोहरा मान है।',
    'doesnt_contain' => 'The :attribute field must not contain any of the following: :values.',
    'doesnt_end_with' => 'The :attribute field must not end with one of the following: :values.',
    'doesnt_start_with' => 'The :attribute field must not start with one of the following: :values.',
    'email' => '\':attribute मान्य ईमेल पता होना चाहिए।',
    'encoding' => 'The :attribute field must be encoded in :encoding.',
    'ends_with' => 'The :attribute field must end with one of the following: :values.',
    'enum' => 'The selected :attribute is invalid.',
    'exists' => 'चुना गया :attribute अमान्य है।',
    'extensions' => '\':attribute में इन एक्सटेंशन में से एक होना चाहिए: :values।',
    'file' => 'The :attribute field must be a file.',
    'filled' => '\':attribute फ़ील्ड में मान होना चाहिए।',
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
    'hex_color' => '\':attribute मान्य हेक्स रंग होना चाहिए।',
    'image' => '\':attribute छवि होनी चाहिए।',
    'in' => 'चुना गया :attribute अमान्य है।',
    'in_array' => 'The :attribute field must exist in :other.',
    'in_array_keys' => 'The :attribute field must contain at least one of the following keys: :values.',
    'integer' => '\':attribute पूर्णांक होना चाहिए।',
    'ip' => 'The :attribute field must be a valid IP address.',
    'ipv4' => 'The :attribute field must be a valid IPv4 address.',
    'ipv6' => 'The :attribute field must be a valid IPv6 address.',
    'json' => '\':attribute मान्य JSON स्ट्रिंग होनी चाहिए।',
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
        'numeric' => '\':attribute अधिकतम :max होना चाहिए।',
        'file' => '\':attribute अधिकतम :max किलोबाइट होना चाहिए।',
        'string' => '\':attribute अधिकतम :max अक्षर होना चाहिए।',
        'array' => '\':attribute में अधिकतम :max आइटम होने चाहिए।',
    ],
    'max_digits' => 'The :attribute field must not have more than :max digits.',
    'mimes' => '\':attribute प्रकार की फ़ाइल होनी चाहिए: :values।',
    'mimetypes' => '\':attribute प्रकार की फ़ाइल होनी चाहिए: :values।',
    'min' => [
        'numeric' => '\':attribute कम से कम :min होना चाहिए।',
        'file' => '\':attribute कम से कम :min किलोबाइट होना चाहिए।',
        'string' => '\':attribute कम से कम :min अक्षर होना चाहिए।',
        'array' => '\':attribute में कम से कम :min आइटम होने चाहिए।',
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
        'letters' => 'पासवर्ड में कम से कम एक अक्षर होना चाहिए।',
        'mixed' => 'पासवर्ड में बड़े और छोटे दोनों अक्षर होने चाहिए।',
        'numbers' => 'पासवर्ड में कम से कम एक अंक होना चाहिए।',
        'symbols' => 'पासवर्ड में कम से कम एक प्रतीक होना चाहिए।',
        'uncompromised' => 'दिया गया पासवर्ड डेटा उल्लंघन में पाया गया है। कृपया दूसरा पासवर्ड चुनें।',
    ],
    'present' => '\':attribute फ़ील्ड मौजूद होना चाहिए।',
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
    'required' => '\':attribute फ़ील्ड आवश्यक है।',
    'required_array_keys' => 'The :attribute field must contain entries for: :values.',
    'required_if' => '\':other :value होने पर :attribute फ़ील्ड आवश्यक है।',
    'required_if_accepted' => 'The :attribute field is required when :other is accepted.',
    'required_if_declined' => 'The :attribute field is required when :other is declined.',
    'required_unless' => 'The :attribute field is required unless :other is in :values.',
    'required_with' => 'The :attribute field is required when :values is present.',
    'required_with_all' => 'The :attribute field is required when :values are present.',
    'required_without' => 'The :attribute field is required when :values is not present.',
    'required_without_all' => 'The :attribute field is required when none of :values are present.',
    'same' => '\':attribute और :other मेल खाने चाहिए।',
    'size' => [
        'numeric' => '\':attribute :size होना चाहिए।',
        'file' => '\':attribute :size किलोबाइट होना चाहिए।',
        'string' => '\':attribute :size अक्षर होना चाहिए।',
        'array' => '\':attribute में :size आइटम होने चाहिए।',
    ],
    'starts_with' => 'The :attribute field must start with one of the following: :values.',
    'string' => 'The :attribute field must be a string.',
    'timezone' => '\':attribute मान्य समय क्षेत्र होना चाहिए।',
    'unique' => '\':attribute पहले से उपयोग में है।',
    'uploaded' => '\':attribute अपलोड विफल रहा।',
    'uppercase' => 'The :attribute field must be uppercase.',
    'url' => '\':attribute मान्य URL होना चाहिए।',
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
        'email' => 'ईमेल पता',
        'password' => 'पासवर्ड',
        'password_confirmation' => 'पासवर्ड पुष्टि',
        'phone' => 'फोन नंबर',
        'code' => 'कोड',
        'terms' => 'शर्तें',
        'locale' => 'भाषा',
        'timezone' => 'समय क्षेत्र',
        'avatar' => 'अवतार',
        'current_password' => 'वर्तमान पासवर्ड',
        'new_password' => 'नया पासवर्ड',
        'city' => 'शहर',
        'line1' => 'पता',
        'country_id' => 'देश',
        'settings' => 'सेटिंग्स',
        'value' => 'मान',
        'key' => 'कुंजी',
    ],

];
