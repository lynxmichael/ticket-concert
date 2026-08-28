<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTicketTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'integer', 'min:0'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'quantity_total' => ['required', 'integer', 'min:1'],
        ];
    }
}
