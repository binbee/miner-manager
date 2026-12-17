<?php

namespace App\Http\Requests;

use App\Rules\StratumPoolUrl;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreMinerRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * user_id is deliberately absent: the owner always comes from the logged-in user.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'ip_address' => ['required', 'ip'],
            'pool_url' => ['required', new StratumPoolUrl],
            'worker_name' => ['required', 'string', 'max:255'],
        ];
    }
}
