<?php

namespace App\Http\Requests\Admin\Platform;

use Illuminate\Foundation\Http\FormRequest;

/**
 * "Nuovo amministratore" dall'area della piattaforma (12.8, ADR-0024): solo l'email. L'unicità la
 * controlla PlatformAdmins (409 USER_EMAIL_TAKEN).
 */
final class StorePlatformAdminRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
        ];
    }
}
