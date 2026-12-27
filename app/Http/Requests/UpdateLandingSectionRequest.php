<?php

namespace App\Http\Requests;

use App\Support\LandingContent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** One section of the landing page. Every value is shown as plain text, never as HTML. */
class UpdateLandingSectionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $short = ['required', 'string', 'max:120'];
        $text = ['required', 'string', 'max:400'];
        $long = ['required', 'string', 'max:3000'];
        // `dimensions` opens the picture itself, whatever the file says it is.
        $file = ['nullable', 'bail', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:min_width=1'];
        // A photo kept as it is: one this section already shows, not any address.
        $kept = ['nullable', 'string', Rule::in(LandingContent::photosIn($this->section()))];

        return match ($this->section()) {
            'hero' => [
                'welcome' => $short,
                'title'   => $short,
                'text'    => $text,
                'src'     => ['required_without:file', ...$kept],
                'file'    => $file,
            ],
            'steps' => [
                'heading'       => $short,
                'text'          => $text,
                'items'         => ['required', 'list', 'size:' . LandingContent::STEPS],
                'items.*.title' => $short,
                'items.*.text'  => $text,
                'video_heading' => $short,
                'video_text'    => $long,
            ],
            'links' => [
                'heading'       => $short,
                'items'         => ['nullable', 'list', 'max:12'],
                'items.*.icon'  => ['required', Rule::in(LandingContent::ICONS)],
                'items.*.title' => $short,
                'items.*.text'  => ['nullable', 'string', 'max:400'],
                // A web address, or a page or file of this site. Never "javascript:" or "//elsewhere".
                'items.*.url' => ['required', 'string', 'max:1000', 'regex:~^(https?://[^\s/]|/(?![/\\\\]))[^\s]*$~i'],
            ],
            'announcements' => [
                'heading'       => $short,
                'text'          => $text,
                'photos'        => ['nullable', 'list', 'max:8'],
                'photos.*.src'  => ['required_without:photos.*.file', ...$kept],
                'photos.*.file' => $file,
                'photos.*.alt'  => ['required', 'string', 'max:300'],
            ],
            default => [
                'heading' => $short,
                'text'    => $long,
                'points'  => ['nullable', 'string', 'max:2000'],
                'src'     => ['required_without:file', ...$kept],
                'file'    => $file,
                'alt'     => ['required', 'string', 'max:300'],
            ],
        };
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required'                      => 'Please fill this in.',
            'src.required_without'          => 'Please choose a photo.',
            'photos.*.src.required_without' => 'Please choose a photo.',
            'in'                            => 'This photo is no longer on the page. Please choose it again.',
            'mimes'                         => 'The photo must be a JPG, PNG or WebP.',
            'dimensions'                    => 'This photo cannot be opened. Please try another one.',
            'file.max'                      => 'The photo must be 5 MB or smaller.',
            'photos.*.file.max'             => 'The photo must be 5 MB or smaller.',
            'items.*.url.regex'             => 'Start the link with https://, or with / for a page of this site.',
        ];
    }

    public function section(): string
    {
        return (string) $this->route('section');
    }

    /** @return array<string, mixed> What to store: uploads saved, and each photo as its address. */
    public function content(): array
    {
        $data = $this->validated();

        foreach (['text', 'video_text', 'points'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = str_replace("\r\n", "\n", (string) $data[$field]);
            }
        }

        if (in_array($this->section(), ['hero', 'about'], true)) {
            $data['photo'] = $this->photo($data);
            unset($data['src'], $data['file']);
        }

        if ($this->section() === 'announcements') {
            $photos = $data['photos'] ?? [];
            // Validation lists the kept photos before the new ones.
            ksort($photos);
            $data['photos'] = array_map(fn (array $photo): array => ['src' => $this->photo($photo), 'alt' => $photo['alt']], $photos);
        }

        if ($this->section() === 'links') {
            $data['items'] = array_map(fn (array $item): array => [...$item, 'text' => (string) ($item['text'] ?? '')], $data['items'] ?? []);
        }

        return $data;
    }

    /** @param  array<string, mixed>  $photo */
    private function photo(array $photo): string
    {
        return ($photo['file'] ?? null) instanceof UploadedFile ? LandingContent::storePhoto($photo['file']) : (string) $photo['src'];
    }
}
