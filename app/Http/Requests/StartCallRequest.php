<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartCallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'callee_id' => ['required', 'integer', Rule::notIn([$this->user()->id]), Rule::exists('users', 'id')->where(fn ($query) => $query->where('active', true)->whereNotNull('approved_at')->where('role', '!=', 'pending'))],
            'call_type' => ['sometimes', Rule::in(['voice', 'video'])],
            'offer' => 'required|array:type,sdp',
            'offer.type' => ['required', Rule::in(['offer'])],
            'offer.sdp' => 'required|string|max:65536',
        ];
    }
}
