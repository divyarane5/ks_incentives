<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BookingRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        // "+ New developer" / "+ New project" picked in the list: use the typed name instead.
        // A name typed earlier is ignored once an existing one is picked again.
        $merge = [];
        foreach (['developer' => 'new_developer_name', 'project' => 'new_project_name'] as $key => $field) {
            $picked = $this->input($key . '_id');
            if ($picked === 'new') {
                $merge[$key . '_id'] = null;
                $merge[$field] = trim(preg_replace('/\s+/', ' ', (string) $this->input($field))) ?: null;
            } else {
                $merge[$field] = null;
            }
        }
        if ($merge['new_project_name'] === null) {
            $merge['new_project_base_percent'] = null;
            $merge['new_project_rera'] = null;
        }
        $this->merge($merge);
    }

    public function rules()
    {
        $isCreate = $this->isMethod('post');

        return [
            // The fields marked * on the booking form.
            'booking_date' => 'required|date|after_or_equal:2015-01-01|before_or_equal:' . now()->addYear()->toDateString(),
            'client_name' => 'required|string|max:255',
            'client_contact' => 'nullable|string|max:255',
            'lead_source' => 'nullable|string|max:255',
            'tower' => 'nullable|string|max:255',
            'wing' => 'nullable|string|max:255',
            'flat_no' => 'nullable|string|max:255',
            'configuration' => 'nullable|string|max:255',

            // Pick from the list, or (on Add Booking) type a new one.
            'developer_id' => ($isCreate ? 'required_without:new_developer_name|nullable' : 'required') . '|exists:developers,id,deleted_at,NULL',
            'project_id' => ($isCreate ? 'required_without:new_project_name|nullable' : 'required') . '|exists:projects,id,deleted_at,NULL',
            'new_developer_name' => 'nullable|string|max:255',
            'new_project_name' => 'nullable|string|max:255',
            'new_project_base_percent' => 'required_with:new_project_name|nullable|numeric|min:0|max:100',
            'new_project_rera' => 'nullable|string|max:255',

            'agreement_value' => 'required|numeric|min:0',
            'sales_user_id' => 'required|exists:users,id',
            'booking_amount' => 'nullable|numeric|min:0',
            'additional_kicker' => 'nullable|numeric|min:0',
            'passback' => 'nullable|numeric|min:0',
            'registration_date' => 'nullable|date|after_or_equal:2015-01-01',
            'remark' => 'nullable|string|max:5000',
        ];
    }

    public function messages()
    {
        return [
            'developer_id.required_without' => 'Pick a developer, or choose "+ New developer" and type its name.',
            'project_id.required_without' => 'Pick a project, or choose "+ New project" and type its name.',
            'new_project_base_percent.required_with' => 'Enter the base brokerage % for the new project.',
            'sales_user_id.required' => 'Pick the sales person who made this booking.',
        ];
    }

    public function attributes()
    {
        return [
            'developer_id' => 'developer',
            'project_id' => 'project',
            'new_developer_name' => 'new developer name',
            'new_project_name' => 'new project name',
            'new_project_base_percent' => 'base brokerage %',
            'sales_user_id' => 'sales person',
        ];
    }
}
