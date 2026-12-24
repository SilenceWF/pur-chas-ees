<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\PurchaseRequest;
use App\Services\Audit;
use App\Services\Flow;
use App\Support\Forms;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\Request;

/** Admin → Forms: what each form asks and who signs it. */
class FormController extends Controller
{
    public function index(Flow $flow)
    {
        return view('admin.forms.index', ['chains' => collect(PurchaseRequest::TYPES)->mapWithKeys(fn ($t) => [$t => $flow->steps($t)])->all()]);
    }

    public function edit(string $type, Flow $flow)
    {
        // After a refused save, show what was typed rather than what is stored.
        $definition = Forms::get($type);
        $state = [
            'title' => old('title', $definition['title']),
            'pdf_title' => old('pdf_title', $definition['pdf_title']),
            'summary' => old('summary', $definition['summary']),
            'fields' => array_values(old('fields', $definition['fields'])),
            'columns' => old('columns', $definition['columns']),
            'steps' => array_values(old('steps', array_map(fn ($s) => [
                ...$s, 'min_amount' => isset($s['min_amount']) ? Money::number($s['min_amount'], 2) : '',
            ], $flow->steps($type)))),
        ];

        return view('admin.forms.edit', [
            'type' => $type,
            'state' => $state,
            'departments' => Department::orderBy('sort_order')->get(),
            'fallback' => old('fallback', setting('flow.fallback', Flow::FALLBACK)),
            'handler' => old('handler', $type === 'purchase' ? Flow::orderingDepartment() : Flow::payoutDepartment()),
        ]);
    }

    public function update(Request $request, string $type, Settings $settings)
    {
        $departments = Department::pluck('key')->all();
        $input = $request->validate([
            'title' => 'array', 'pdf_title' => 'array', 'summary' => 'array', 'columns' => 'array',
            'fields' => 'required|array|max:60',
            'steps' => 'required|array|max:12',
            'handler' => 'required|string',
            'fallback' => 'required|string',
        ]);
        // validate() keeps only what it has rules for inside arrays it was told about: all of them here.
        [$definition, $errors] = Forms::normalise($type, $input);
        [$steps, $stepErrors] = Flow::normalise($input['steps'], $departments);
        $errors = array_merge($errors, $stepErrors);
        if (! in_array($input['handler'], $departments, true) || ! Flow::validApprover($input['fallback'], $departments) || $input['fallback'] === 'department_lead') {
            $errors[] = __('admin.forms.errors.handler');
        }
        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        $settings->set('forms', array_merge((array) $settings->get('forms', []), [$type => $definition]));
        $flow = (array) $settings->get('flow', []);
        if ($type === 'purchase') {
            unset($flow['steps']);
        }
        $settings->set('flow', array_merge($flow, [
            $type => $steps,
            $type === 'purchase' ? 'ordering_department' : 'payout_department' => $input['handler'],
            'fallback' => $input['fallback'],
        ]));
        $settings->customise('forms.'.$type);
        $settings->customise('flow.'.$type);
        Audit::log('form.updated', null, ['form' => $type, 'fields' => count($definition['fields']), 'steps' => array_column($steps, 'approver')]);

        return redirect()->route('admin.forms.edit', $type)->with('status', __('admin.forms.saved'));
    }

    /** Back to the standard form and chain. */
    public function reset(string $type, Settings $settings)
    {
        $forms = (array) $settings->get('forms', []);
        unset($forms[$type]);
        $settings->set('forms', $forms);
        $flow = (array) $settings->get('flow', []);
        unset($flow[$type]);
        if ($type === 'purchase') {
            unset($flow['steps']);
        }
        $settings->set('flow', $flow);
        $settings->customise('forms.'.$type, false);
        $settings->customise('flow.'.$type, false);
        Audit::log('form.reset', null, ['form' => $type]);

        return redirect()->route('admin.forms.edit', $type)->with('status', __('admin.forms.was_reset'));
    }
}
