<?php

namespace App\Repositories\CheckIn;

use App\Repositories\BaseRepository;
use App\Models\CheckIn;
use App\Http\Resources\CheckInResource;

class IndexCheckInRepository extends BaseRepository
{
    public function execute($request){
        $request->validate([
            'per_page' => 'sometimes|nullable|integer|min:1|max:100',
            'page' => 'sometimes|nullable|integer|min:1',
            'search' => 'sometimes|nullable|string|max:255',
            'date_from' => 'sometimes|nullable|date',
            'date_to' => 'sometimes|nullable|date',
        ]);

        $checkIns = CheckIn::with(['user', 'bed']);

        if ($request->filled('search')) {
            $search = $request->search;

            // Grouped so the OR doesn't escape the date filters below.
            $checkIns->where(function ($query) use ($search) {
                $query->whereHas('user', function ($q) use ($search) {
                    $q->fullNameLike($search);
                })->orWhere('reason_for_visit', 'like', "%{$search}%");
            });
        }

        if ($request->filled('date_from')) {
            $checkIns->whereDate('check_in_time', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $checkIns->whereDate('check_in_time', '<=', $request->date_to);
        }

        // Newest first; id breaks ties so results are stable.
        $checkIns
            ->orderByDesc('check_in_time')
            ->orderByDesc('id');

        // No per_page = "all": return every filtered item, unpaginated.
        if ($request->filled('per_page')) {
            $results = $checkIns->paginate((int) $request->per_page);
            $paginationData = $this->pagePaginationData($results);
        } else {
            $results = $checkIns->get();
            $paginationData = null;
        }

        return $this->success('Check-ins retrieved successfully.', [
            'check_ins' => CheckInResource::collection($results),
            'pagination' => $paginationData,
        ], 200);
    }
}
