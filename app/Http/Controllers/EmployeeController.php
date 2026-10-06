<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $showInactive = $request->boolean('show_inactive');

        $employees = Employee::with(['accessPoints', 'keys'])
            ->when(! $showInactive, fn ($query) => $query->where('is_active', true))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $like = '%'.$search.'%';
                    $q->where('last_name', 'ilike', $like)
                        ->orWhere('first_name', 'ilike', $like)
                        ->orWhere('middle_name', 'ilike', $like)
                        // emp_code is an integer column, and Postgres has no integer ~~* text
                        // operator, so matching it with ilike directly aborted the whole query
                        // ("operator does not exist: integer ~~* unknown") — every non-empty
                        // search on this page was a 500. Cast first, as AccessEventController
                        // already does for the same column.
                        ->orWhereRaw('CAST(emp_code AS TEXT) ilike ?', [$like])
                        ->orWhere('position', 'ilike', $like)
                        ->orWhere('department', 'ilike', $like)
                        ->orWhereHas('keys', fn ($k) => $k->where('value', 'ilike', $like));
                });
            })
            ->latest()
            ->paginate(30)
            ->withQueryString();

        // Inactive employees are kept (not deleted — access_events and employee_keys still
        // reference them) but shouldn't clutter the default list. Shown only via the toggle.
        $inactiveCount = Employee::where('is_active', false)->count();

        return view('employees.index', compact('employees', 'search', 'showInactive', 'inactiveCount'));
    }

    public function photo(Employee $employee): BinaryFileResponse
    {
        $path = $employee->photoAbsolutePath();

        if ($path === null) {
            abort(404);
        }

        return response()->file($path, ['Content-Type' => 'image/jpeg']);
    }

    public function show(Employee $employee): View
    {
        $employee->load(['accessPoints', 'syncLogs' => fn ($q) => $q->latest()->limit(20)]);

        $recentEvents = $employee->accessEvents()
            ->with(['hikvisionTerminal', 'accessPoint'])
            ->latest('event_time')
            ->limit(20)
            ->get();

        return view('employees.show', compact('employee', 'recentEvents'));
    }
}
