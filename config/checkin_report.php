<?php

return [
    // chart key => accepted field names (case-insensitive, matched against the latest version's field_name)
    'personal_info_fields' => [
        'gender'          => ['gender', 'sex'],
        'religion'        => ['religion'],
        'nationality'     => ['nationality', 'citizenship'],
        'education_level' => ['education level', 'educational level', 'year level', 'grade level'],
    ],

    'birthdate_field' => ['birthdate', 'birthday', 'date of birth'],

    // column on check_ins
    'reason_column' => 'reason_for_visit',
];
