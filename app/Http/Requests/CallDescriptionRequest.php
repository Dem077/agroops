<?php

namespace App\Http\Requests;

use App\Models\VoiceCall;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CallDescriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $call = $this->route('voiceCall');
        abort_unless($this->user() && $call instanceof VoiceCall && in_array($this->user()->id, [$call->caller_id, $call->callee_id], true), 404);

        return true;
    }

    public function rules(): array
    {
        return ['description' => 'required|array:type,sdp', 'description.type' => ['required', Rule::in(['offer', 'answer'])], 'description.sdp' => 'required|string|max:65536'];
    }
}
