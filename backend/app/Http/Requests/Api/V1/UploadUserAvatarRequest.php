<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UploadUserAvatarRequest extends FormRequest
{
    /** Anyone may change their own photo (My profile); only user managers may change someone else's. */
    public function authorize(): bool
    {
        if ($this->route('user') === null) {
            return $this->user() !== null;
        }

        return $this->user()?->can('users.manage') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.required' => 'Please choose a photo.',
            'photo.image' => 'The file must be a photo (JPG, PNG or WEBP).',
            'photo.mimes' => 'The file must be a photo (JPG, PNG or WEBP).',
            'photo.max' => 'The photo is too large. Please choose one under 5 MB.',
        ];
    }
}
