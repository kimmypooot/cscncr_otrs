<?php

namespace App\Http\Requests;

use App\Mail\ParticipantNotice;
use App\Models\EmailTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendParticipantNoticeRequest extends FormRequest
{
    /**
     * shortcut: one page of the list per send, because mail goes out during the
     * request. Move to a queue worker if the host ever allows one.
     */
    public const MAX_RECIPIENTS = 50;

    /** Who may be emailed is decided per participant, in the service. */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $zoomOnly = Rule::excludeIf($this->input('type') !== ParticipantNotice::ZOOM_LINK);

        return [
            'type'       => ['required', Rule::in(EmailTemplate::available()->map->key())],
            'ids'        => ['required', 'array', 'max:' . self::MAX_RECIPIENTS],
            'ids.*'      => ['integer', 'distinct'],
            'zoom_link'  => [$zoomOnly, 'required', 'url:https', 'max:1000'],
            'advisory'   => [$zoomOnly, 'nullable', 'file', 'mimes:pdf', 'extensions:pdf', 'max:5120'],
            'background' => [$zoomOnly, 'nullable', 'file', 'mimes:jpg,jpeg,png', 'extensions:jpg,jpeg,png', 'max:5120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'type.in'       => 'That email template no longer exists. Reload the page.',
            'ids.required'  => 'Please select at least one participant.',
            'zoom_link.url' => 'Enter the full Zoom link, starting with https://',
        ];
    }
}
