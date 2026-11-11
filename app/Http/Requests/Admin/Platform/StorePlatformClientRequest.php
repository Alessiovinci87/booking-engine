<?php

namespace App\Http\Requests\Admin\Platform;

use Illuminate\Foundation\Http\FormRequest;

/**
 * "Nuovo cliente" dall'area della piattaforma (11.2, ADR-0023 punto 4): nome dell'attività, email del
 * gestore, slug (prima parte del link, stesse regole di TenantProvisioning::slugIsValid). L'unicità di
 * slug ed email la controlla PlatformClients (409 TENANT_SLUG_TAKEN, USER_EMAIL_TAKEN).
 */
final class StorePlatformClientRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'owner_email' => ['required', 'string', 'email:rfc', 'max:254'],
            'slug' => ['required', 'string', 'regex:/^[a-z0-9]([a-z0-9-]{1,61}[a-z0-9])?$/'],
        ];
    }
}
