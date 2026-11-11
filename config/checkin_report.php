<?php

return [
    // dimension => list of sources; each source is a list of accepted field names
    // (case-insensitive, matched against the latest version's field_name).
    // When a dimension has several sources, the first non-empty answer wins.
    'personal_info_fields' => [
        'gender'      => [['gender', 'sex']],
        'religion'    => [['religion']],
        'nationality' => [['nationality', 'citizenship']],
        'year_level'  => [['grade level'], ['year level']], // basic ed + college
    ],

    'birthdate_field' => [['birthdate', 'birthday', 'date of birth']],

    'reason_column' => 'reason_for_visit',
];
