<?php

namespace App\Http\Requests;

use App\Http\Requests\Request;

class UploadRequest extends Request
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return
        [
            'name' => 'required|min:3',
            // Certifications are PDFs or photos. Anything else (html, svg, scripts)
            // is rejected. 9 MB stays under PHP's 10M post_max_size so the user
            // gets a validation message instead of an empty request.
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,gif,webp,heic|max:9216'
        ];
    }
}
