<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(self::INPUT_FIELDS)]
class Company extends Model
{
    use HasFactory, HasUuids;

    public const INPUT_FIELDS = [
        'legal_name', 'trade_name', 'tax_type', 'tax_number', 'organization_type',
        'incorporation_country', 'incorporation_date', 'country', 'region', 'county', 'city',
        'address_line1', 'address_line2', 'postal_code', 'phone', 'secondary_phone', 'email',
        'website', 'logo_id', 'description', 'contact_first_name', 'contact_last_name',
        'contact_position', 'contact_phone', 'contact_email',
    ];

    protected $hidden = ['tax_key'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['incorporation_date' => 'date', 'version' => 'integer'];
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (! $user->enabled) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->is_superadmin) {
            return $query;
        }

        return $query->whereExists(function ($membership) use ($user): void {
            $membership->selectRaw('1')->from('company_users')
                ->whereColumn('company_users.company_id', 'companies.id')
                ->where('user_id', $user->id)->where('enabled', true)->where('role_code', 'admin');
        });
    }
}
