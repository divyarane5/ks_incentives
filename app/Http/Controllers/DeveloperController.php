<?php

namespace App\Http\Controllers;

use App\Models\Developer;
use App\Http\Requests\DeveloperRequest;
use DataTables;
use Illuminate\Http\Request;

class DeveloperController extends Controller
{
    function __construct()
    {
        $this->middleware('permission:developer-view', ['only' => ['index']]);
        $this->middleware('permission:developer-create', ['only' => ['create','store']]);
        $this->middleware('permission:developer-edit', ['only' => ['edit','update']]);
        $this->middleware('permission:developer-delete', ['only' => ['destroy']]);

    }
    public static function formatIndianAmount($amount)
    {
        if ($amount >= 10000000) {
            return rtrim(rtrim(number_format($amount / 10000000, 2), '0'), '.') . ' Cr';
        } elseif ($amount >= 100000) {
            return rtrim(rtrim(number_format($amount / 100000, 2), '0'), '.') . ' L';
        } else {
            return number_format($amount, 2);
        }
    }
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $data = Developer::with(['ladders', 'billingEntities'])
                    ->orderByDesc('id');
            return DataTables::of($data)
            ->filter(function ($query) use ($request) {

                if ($search = $request->input('search.value')) {

                    $query->where(function ($q) use ($search) {

                        $q->where('developers.id', 'like', "%{$search}%")
                        ->orWhere('developers.name', 'like', "%{$search}%")
                        ->orWhere('developers.status', 'like', "%{$search}%")
                        ->orWhere('developers.created_at', 'like', "%{$search}%");
                        
                        // 🔥 ladder search
                        $q->orWhereHas('ladders', function ($q2) use ($search) {
                            $q2->where('min_aop', 'like', "%{$search}%")
                            ->orWhere('max_aop', 'like', "%{$search}%")
                            ->orWhere('ladder', 'like', "%{$search}%")
                            ->orWhere('aop_s_date', 'like', "%{$search}%")
                            ->orWhere('aop_e_date', 'like', "%{$search}%");
                        });
                        $q->orWhereHas('billingEntities', function ($q3) use ($search) {
                            $q3->where('entity_name', 'like', "%{$search}%")
                            ->orWhere('gstin', 'like', "%{$search}%");
                        });

                    });
                }

            })
                ->addColumn('name', function ($row) {
                    return $row->name;
                })
                ->addColumn('view_billing_entities', function ($row) {

                    if ($row->billingEntities->isEmpty()) {
                        return '-';
                    }

                    $html = '
                        <button class="btn btn-sm btn-info"
                            type="button"
                            data-bs-toggle="collapse"
                            data-bs-target="#entities-'.$row->id.'">
                            View Entities
                        </button>

                        <div class="collapse mt-2" id="entities-'.$row->id.'">
                            <ul class="list-group">';

                    foreach ($row->billingEntities as $entity) {

                        $html .= '
                            <li class="list-group-item">
                                <strong>'.$entity->entity_name.'</strong>
                                <br>
                                GSTIN: '.($entity->gstin ?? '-').'
                            </li>';
                    }

                    $html .= '
                            </ul>
                        </div>';

                    return $html;
                })
                ->addColumn('view_ladders', function ($row) {

                    if ($row->ladders->isEmpty()) {
                        return '-';
                    }

                    $html = '
                        <button class="btn btn-sm btn-warning" type="button"
                            data-bs-toggle="collapse"
                            data-bs-target="#ladders-'.$row->id.'">
                            View Ladders
                        </button>

                        <div class="collapse mt-2" id="ladders-'.$row->id.'">
                            <ul class="list-group">';

                    foreach ($row->ladders as $ladder) {

                        $html .= '
                            <li class="list-group-item">
                                <strong>'.date('d M Y', strtotime($ladder->aop_s_date)).'</strong>
                                →
                                <strong>'.date('d M Y', strtotime($ladder->aop_e_date)).'</strong>
                                <br>
                                AOP: '.self::formatIndianAmount($ladder->min_aop).' - '.self::formatIndianAmount($ladder->max_aop).'
                                | Brokerage: '.$ladder->ladder.'%
                            </li>';
                    }

                    $html .= '
                            </ul>
                        </div>';

                    return $html;
                })
                ->addColumn('status', function ($row) {
                    return $row->status;
                })
                ->addColumn('created_at', function ($row) {
                    return date("d-m-Y", strtotime($row->created_at));
                })
                ->addColumn('updated_at', function ($row) {
                    return ($row->updated_at != "") ? date("d-m-Y", strtotime($row->updated_at)) : '-';
                })
                ->addColumn('action', function ($row) {
                    $actions = '';
                    if (auth()->user()->can('developer-edit')) {
                        $actions .= '<a class="dropdown-item" href="'.route('developer.edit', $row->id).'"
                                        ><i class="bx bx-edit-alt me-1"></i> Edit</a>';
                    }

                    if (auth()->user()->can('developer-delete')) {
                        $actions .= '<button class="dropdown-item" onclick="deleteDeveloper('.$row->id.')"
                                        ><i class="bx bx-trash me-1"></i> Delete</button>
                                    <form id="'.$row->id.'" action="'.route('developer.destroy', $row->id).'" method="POST" class="d-none">
                                        '.csrf_field().'
                                        '.method_field('delete').'
                                    </form>';
                    }
                    if (!empty($actions)) {
                        return '<div class="dropdown">
                                        <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown">
                                        <i class="bx bx-dots-vertical-rounded"></i>
                                        </button>
                                        <div class="dropdown-menu">
                                        '.$actions.'
                                        </div>
                                    </div>';
                    }
                    return '';
                })
                ->rawColumns(['action','view_ladders','view_billing_entities'])
                ->make(true);
        }
        return view('developer.index');
    }

    public function create()
    {
        return view('developer.create');
    }

    public function store(Request $request)
    {
        // echo "<pre>"; 
        // print_r($request->all()); exit;
        $request->validate([
            'name' => 'required|string|max:255',

            'min_aop.*' => 'nullable|numeric',
            'max_aop.*' => 'nullable|numeric',
            'ladder.*'  => 'nullable|numeric',
            'aop_s_date.*' => 'nullable|date',
            'aop_e_date.*' => 'nullable|date',
            'entity_name.*' => 'nullable|string|max:255',
            'gstin.*'       => 'nullable|string|max:255',
        ]);

        $developer = Developer::create([
            'name' => $request->name,
        ]);
        // 🔥 Billing Entities
        if ($request->entity_name) {

            foreach ($request->entity_name as $key => $entityName) {

                if (
                    empty($request->entity_name[$key]) &&
                    empty($request->gstin[$key])
                ) {
                    continue;
                }

                $developer->billingEntities()->create([
                    'entity_name' => $entityName,
                    'gstin'       => $request->gstin[$key] ?? null,
                ]);
            }
        }
        if ($request->min_aop) {

        foreach ($request->min_aop as $key => $minAop) {

                // ✅ Skip completely empty rows
                if (
                    empty($request->min_aop[$key]) &&
                    empty($request->max_aop[$key]) &&
                    empty($request->ladder[$key]) &&
                    empty($request->aop_s_date[$key]) &&
                    empty($request->aop_e_date[$key])
                ) {
                    continue;
                }

                $developer->ladders()->create([
                    'aop' => $minAop." - ".$request->max_aop[$key],
                    'min_aop'    => $minAop,
                    'max_aop'    => $request->max_aop[$key],
                    'ladder'     => $request->ladder[$key],
                    'aop_s_date' => $request->aop_s_date[$key],
                    'aop_e_date' => $request->aop_e_date[$key],
                    'ladder_type'=> 'flat',
                    'created_by' => auth()->id(),
                ]);
            }
        }

        return redirect()->route('developer.index')
            ->with('success', 'Developer created successfully.');
    }
    
    public function edit($id)
    {
        $developer = Developer::with('ladders')->findOrFail($id);

        return view('developer.edit', compact('developer'));
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',

            'min_aop.*' => 'nullable|numeric',
            'max_aop.*' => 'nullable|numeric',
            'ladder.*'  => 'nullable|numeric',
            'aop_s_date.*' => 'nullable|date',
            'aop_e_date.*' => 'nullable|date',
            'entity_name.*' => 'nullable|string|max:255',
            'gstin.*'       => 'nullable|string|max:255',
        ]);

        $developer = Developer::findOrFail($id);

        $developer->update([
            'name' => $request->name,
        ]);

        // 🔥 Delete old ladders
        $developer->ladders()->delete();

        // 🔥 Recreate ladders
        if ($request->min_aop) {

            foreach ($request->min_aop as $key => $minAop) {

                // ✅ Skip completely empty rows
                if (
                    empty($request->min_aop[$key]) &&
                    empty($request->max_aop[$key]) &&
                    empty($request->ladder[$key]) &&
                    empty($request->aop_s_date[$key]) &&
                    empty($request->aop_e_date[$key])
                ) {
                    continue;
                }

                $developer->ladders()->create([
                    'aop' => $minAop." - ".$request->max_aop[$key],
                    'min_aop'    => $minAop,
                    'max_aop'    => $request->max_aop[$key],
                    'ladder'     => $request->ladder[$key],
                    'aop_s_date' => $request->aop_s_date[$key],
                    'aop_e_date' => $request->aop_e_date[$key],
                    'ladder_type'=> 'flat',
                    'created_by' => auth()->id(),
                ]);
            }
        }
        // Billing entities: change the existing ones in place, so invoices that point at them keep their link.
        $keep = [];
        foreach ((array) $request->entity_name as $key => $entityName) {
            $entityName = trim((string) $entityName);
            $gstin = trim((string) ($request->gstin[$key] ?? ''));
            if ($entityName === '' && $gstin === '') {
                continue;
            }
            $entityId = $request->entity_id[$key] ?? null;
            $entity = $entityId ? $developer->billingEntities()->find($entityId) : null;
            if ($entity) {
                $entity->update(['entity_name' => $entityName, 'gstin' => $gstin ?: null]);
            } else {
                $entity = $developer->billingEntities()->create(['entity_name' => $entityName, 'gstin' => $gstin ?: null]);
            }
            $keep[] = $entity->id;
        }
        $developer->billingEntities()->whereNotIn('id', $keep ?: [0])->delete();

        // AOP ladder changed: re-run brokerage on this developer's bookings.
        app(\App\Services\BrokerageCalculationService::class)->recalculateDeveloper($developer->id);

        return redirect()->route('developer.index')
            ->with('success', 'Developer updated successfully.');
    }
    public function destroy($id)
    {
        $developer = Developer::findOrFail($id);
        $bookings = \App\Models\Booking::where('developer_id', $id)->count();
        $projects = \App\Models\Project::where('developer_id', $id)->count();
        if ($bookings || $projects) {
            return redirect()->route('developer.index')->with('error', 'Not deleted: ' . e($developer->name) . ' has '
                . $projects . ' project(s) and ' . $bookings . ' booking(s). Move or delete those first.');
        }
        $developer->delete();
        return redirect()->route('developer.index')->with('success', 'Developer Deleted Successfully');
    }
}
