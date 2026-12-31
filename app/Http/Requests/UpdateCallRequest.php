<?php

namespace App\Http\Requests;

use App\Models\VoiceCall;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCallRequest extends FormRequest
{
    public function authorize(): bool
    {
        $call = $this->route('voiceCall');
        abort_unless($this->user() && $call instanceof VoiceCall && in_array($this->user()->id, [$call->caller_id, $call->callee_id], true), 404);

        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['accept', 'decline', 'end', 'fail'])],
            'answer' => 'required_if:action,accept|array:type,sdp',
            'answer.type' => ['required_with:answer', Rule::in(['answer'])],
            'answer.sdp' => 'required_with:answer|string|max:65536',
        ];
    }
}
