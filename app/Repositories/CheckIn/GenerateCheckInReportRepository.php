<?php

namespace App\Repositories\CheckIn;

use App\Models\PersonalInfoField;
use App\Repositories\BaseRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GenerateCheckInReportRepository extends BaseRepository
{
    private const AGE_BUCKETS = ['Under 18', '18-20', '21-23', '24-29', '30+', 'Unspecified'];

    public function execute(Request $request)
    {
        $from = $request->date_from;
        $to   = $request->date_to;

        $fieldIds = $this->resolveFieldIds();

        $baseQuery = function () use ($from, $to) {
            $query = DB::table('check_ins');

            if ($from) {
                $query->whereDate('check_ins.check_in_time', '>=', $from);
            }
            if ($to) {
                $query->whereDate('check_ins.check_in_time', '<=', $to);
            }

            return $query;
        };

        $total = $baseQuery()->count();
        $distributions = [];
        $unavailable = [];

        // reason for visit (column on check_ins)
        $reasonColumn = 'check_ins.' . config('checkin_report.reason_column');
        $distributions['reason_for_visit'] = $this->format(
            $baseQuery()
                ->selectRaw("COALESCE(NULLIF({$reasonColumn}, ''), 'Unspecified') as label, COUNT(*) as count")
                ->groupBy('label')
                ->orderByDesc('count')
                ->get(),
            $total
        );

        // personal info demographics
        foreach (array_keys(config('checkin_report.personal_info_fields')) as $dimension) {
            if (! isset($fieldIds[$dimension])) {
                $distributions[$dimension] = [];
                $unavailable[] = $dimension;
                continue;
            }

            $distributions[$dimension] = $this->format(
                $this->joinAnswer($baseQuery(), $fieldIds[$dimension])
                    ->selectRaw("COALESCE(NULLIF(TRIM(ans.value), ''), 'Unspecified') as label, COUNT(*) as count")
                    ->groupBy('label')
                    ->orderByDesc('count')
                    ->get(),
                $total
            );
        }

        // age groups (derived from birthdate)
        if (isset($fieldIds['birthdate'])) {
            $ageRows = $this->joinAnswer($baseQuery(), $fieldIds['birthdate'])
                ->selectRaw($this->ageBucketSql() . ' as label, COUNT(*) as count')
                ->groupBy('label')
                ->get()
                ->pluck('count', 'label');

            $distributions['age_group'] = $this->format(
                collect(self::AGE_BUCKETS)->map(fn ($bucket) => (object) [
                    'label' => $bucket,
                    'count' => $ageRows[$bucket] ?? 0,
                ]),
                $total
            );
        } else {
            $distributions['age_group'] = [];
            $unavailable[] = 'age_group';
        }

        return $this->success('Check-in report generated successfully.', [
            'period'          => ['from' => $from, 'to' => $to],
            'total_check_ins' => $total,
            'distributions'   => $distributions,
            'unavailable'     => $unavailable, // dimensions whose form field couldn't be found
        ], 200);
    }

    /**
     * Map each dimension to a personal_info_field id using the latest version's field_name.
     */
    private function resolveFieldIds(): array
    {
        $idsByName = PersonalInfoField::with('latestVersion')
            ->get()
            ->mapWithKeys(fn ($field) => [
                mb_strtolower(trim($field->latestVersion?->field_name ?? '')) => $field->id,
            ]);

        $targets = config('checkin_report.personal_info_fields') + [
            'birthdate' => config('checkin_report.birthdate_field'),
        ];

        $resolved = [];
        foreach ($targets as $dimension => $aliases) {
            foreach ($aliases as $alias) {
                if ($idsByName->has(mb_strtolower($alias))) {
                    $resolved[$dimension] = $idsByName[mb_strtolower($alias)];
                    break;
                }
            }
        }

        return $resolved;
    }

    private function joinAnswer($query, int $fieldId)
    {
        return $query->leftJoin('user_personal_infos as ans', function ($join) use ($fieldId) {
            $join->on('ans.user_id', '=', 'check_ins.user_id')
                 ->where('ans.personal_info_field_id', $fieldId);
        });
    }

    private function format($rows, int $total): array
    {
        return collect($rows)->map(fn ($row) => [
            'label'      => $row->label,
            'count'      => (int) $row->count,
            'percentage' => $total > 0 ? round($row->count / $total * 100, 1) : 0,
        ])->values()->all();
    }

    private function ageBucketSql(): string
    {
        $age = "TIMESTAMPDIFF(YEAR, STR_TO_DATE(ans.value, '%Y-%m-%d'), check_ins.check_in_time)";

        return "CASE
            WHEN ans.value IS NULL OR ans.value = '' THEN 'Unspecified'
            WHEN {$age} IS NULL THEN 'Unspecified'
            WHEN {$age} < 18 THEN 'Under 18'
            WHEN {$age} BETWEEN 18 AND 20 THEN '18-20'
            WHEN {$age} BETWEEN 21 AND 23 THEN '21-23'
            WHEN {$age} BETWEEN 24 AND 29 THEN '24-29'
            ELSE '30+'
        END";
    }
}
