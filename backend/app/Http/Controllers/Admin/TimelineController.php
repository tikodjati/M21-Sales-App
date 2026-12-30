<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SalesTimelineService;
use App\Services\VisitScheduleService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class TimelineController extends Controller
{
    public function index(Request $request, SalesTimelineService $timelineService)
    {
        $todayDate = $timelineService->todayJakarta();
        $yesterdayDate = Carbon::now(VisitScheduleService::TIMEZONE)->subDay()->toDateString();
        $selectedDate = $timelineService->parseDateJakarta($request->query('date'));

        $salesUsers = User::where('role', 'sales')
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'username']);

        $selectedSalesId = $request->filled('sales_id') ? (int) $request->query('sales_id') : null;
        $selectedSales = $selectedSalesId
            ? $salesUsers->firstWhere('id', $selectedSalesId) ?? User::where('role', 'sales')->find($selectedSalesId)
            : null;

        $teamSummary = $timelineService->getTeamSummary($selectedDate);
        $timeline = $selectedSales
            ? $timelineService->getDailyTimeline($selectedSales, $selectedDate)
            : null;

        $selectedDateLabel = Carbon::createFromFormat('Y-m-d', $selectedDate, VisitScheduleService::TIMEZONE)
            ->locale('id')
            ->translatedFormat('d M Y');

        return view('admin.timeline.index', compact(
            'todayDate',
            'yesterdayDate',
            'selectedDate',
            'selectedDateLabel',
            'salesUsers',
            'selectedSales',
            'selectedSalesId',
            'teamSummary',
            'timeline'
        ));
    }
}
