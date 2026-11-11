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

        // reason for visit
        $reasonColumn = 'check_ins.' . config('checkin_report.reason_column');
        $distributions['reason_for_visit'] = $this->format(
            $baseQuery()
                ->selectRaw("COALESCE(NULLIF(TRIM({$reasonColumn}), ''), 'Unspecified') as label, COUNT(*) as count")
                ->groupBy('label')
                ->orderByDesc('count')
                ->get(),
            $total
        );

        // personal info demographics (gender, religion, nationality, year level)
        foreach (array_keys(config('checkin_report.personal_info_fields')) as $dimension) {
            if (empty($fieldIds[$dimension])) {
                $distributions[$dimension] = [];
                $unavailable[] = $dimension;
                continue;
            }

            $query = $baseQuery();
            $aliases = $this->joinAnswers($query, $fieldIds[$dimension]);

            $answers = collect($aliases)
                ->map(fn ($alias) => "NULLIF(TRIM({$alias}.value), '')")
                ->implode(', ');

            $distributions[$dimension] = $this->format(
                $query
                    ->selectRaw("COALESCE({$answers}, 'Unspecified') as label, COUNT(*) as count")
                    ->groupBy('label')
                    ->orderByDesc('count')
                    ->get(),
                $total
            );
        }

        // age groups (derived from birthdate)
        if (! empty($fieldIds['birthdate'])) {
            $query = $baseQuery();
            [$alias] = $this->joinAnswers($query, [$fieldIds['birthdate'][0]]);

            $ageRows = $query
                ->selectRaw($this->ageBucketSql($alias) . ' as label, COUNT(*) as count')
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
            'unavailable'     => $unavailable,
        ], 200);
    }

    /**
     * dimension => [personal_info_field ids], one id per configured source that was found.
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
        foreach ($targets as $dimension => $sources) {
            foreach ($sources as $aliases) {
                foreach ($aliases as $alias) {
                    $key = mb_strtolower($alias);
                    if ($idsByName->has($key)) {
                        $resolved[$dimension][] = $idsByName[$key];
                        break; // first matching alias wins for this source
                    }
                }
            }
        }

        return $resolved;
    }

    /**
     * Left-joins one user_personal_infos alias per field id; returns the aliases.
     */
    private function joinAnswers($query, array $fieldIds): array
    {
        $aliases = [];

        foreach (array_values($fieldIds) as $i => $fieldId) {
            $alias = "ans_{$i}";

            $query->leftJoin("user_personal_infos as {$alias}", function ($join) use ($alias, $fieldId) {
                $join->on("{$alias}.user_id", '=', 'check_ins.user_id')
                     ->where("{$alias}.personal_info_field_id", $fieldId);
            });

            $aliases[] = $alias;
        }

        return $aliases;
    }

    private function format($rows, int $total): array
    {
        return collect($rows)->map(fn ($row) => [
            'label'      => $row->label,
            'count'      => (int) $row->count,
            'percentage' => $total > 0 ? round($row->count / $total * 100, 1) : 0,
        ])->values()->all();
    }

    private function ageBucketSql(string $alias): string
    {
        $age = "TIMESTAMPDIFF(YEAR, STR_TO_DATE({$alias}.value, '%Y-%m-%d'), check_ins.check_in_time)";

        return "CASE
            WHEN {$alias}.value IS NULL OR {$alias}.value = '' THEN 'Unspecified'
            WHEN {$age} IS NULL THEN 'Unspecified'
            WHEN {$age} < 18 THEN 'Under 18'
            WHEN {$age} BETWEEN 18 AND 20 THEN '18-20'
            WHEN {$age} BETWEEN 21 AND 23 THEN '21-23'
            WHEN {$age} BETWEEN 24 AND 29 THEN '24-29'
            ELSE '30+'
        END";
    }
}
