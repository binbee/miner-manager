<?php

namespace App\Http\Requests;

use App\Models\Miner;
use App\Rules\StratumPoolUrl;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePoolRequest extends FormRequest
{
    /**
     * Determine whether the logged-in user may update the miner in the route.
     *
     * Runs before validation, so a non-owner gets a 403 without their input being validated.
     */
    public function authorize(): bool
    {
        $miner = $this->route('miner');

        return $miner instanceof Miner && $this->user()->can('update', $miner);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Only pool_url is listed, so validated() can never contain any other field.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'pool_url' => ['required', new StratumPoolUrl],
        ];
    }
}
