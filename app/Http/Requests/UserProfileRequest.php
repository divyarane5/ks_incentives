<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** KeyMe > My details. Name, job, bank and ID details stay with HR. */
class UserProfileRequest extends FormRequest
{
    /** Fields people may change about themselves. */
    public const SELF_FIELDS = [
        'dob', 'blood_group', 'personal_contact', 'personal_email', 'marital_status', 'marriage_date',
        'languages_known', 'education_qualification', 'communication_address', 'permanent_address',
        'emergency_contact_name', 'emergency_contact_relationship', 'emergency_contact_number',
    ];

    public function authorize()
    {
        return (bool) $this->user();
    }

    public function rules()
    {
        $phone = ['nullable', 'regex:/^\+?[0-9 \-]{10,15}$/'];

        return [
            'dob' => 'nullable|date|before:-18 years',
            'blood_group' => 'nullable|string|max:5',
            'personal_contact' => $phone,
            'personal_email' => 'nullable|email|max:190',
            'marital_status' => 'nullable|in:'.implode(',', array_keys(config('constants.MARITAL_STATUS_OPTIONS', []))),
            'marriage_date' => 'nullable|date|before_or_equal:today',
            'languages_known' => 'nullable|string|max:190',
            'education_qualification' => 'nullable|string|max:190',
            'communication_address' => 'nullable|string|max:500',
            'permanent_address' => 'nullable|string|max:500',
            'emergency_contact_name' => 'nullable|string|max:120',
            'emergency_contact_relationship' => 'nullable|string|max:40',
            'emergency_contact_number' => $phone,
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ];
    }

    public function messages()
    {
        return [
            'dob.before' => 'Date of birth must be at least 18 years ago.',
            'personal_contact.regex' => 'Personal mobile should be a 10-digit number.',
            'emergency_contact_number.regex' => 'Emergency number should be a 10-digit number.',
            'photo.image' => 'The photo must be a picture (JPG, PNG or WebP).',
            'photo.max' => 'The photo must be under 5 MB.',
        ];
    }
}
