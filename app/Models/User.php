<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'status', 'phone', 'can_manage_certificates'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'status', 'phone', 'can_manage_certificates'];

    protected $hidden = ['password', 'remember_token'];

    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    public function canAccess(string $permission): bool
    {
        if ($this->status === 'Inactive') {
            return false;
        }

        if ($this->role === 'Administrator') {
            return true;
        }

        $permissions = config('barangay.roles.'.$this->role, []);

        return in_array($permission, $permissions, true);
    }

    public function canManageCertificates(): bool
    {
        return $this->status === 'Active' && $this->can_manage_certificates;
    }

    public function canAuthenticateCases(): bool
    {
        return $this->status === 'Active' && $this->hasRole('Barangay Captain');
    }

    public function canAutoAcceptRegisteredCases(): bool
    {
        return $this->status === 'Active'
            && ($this->hasRole('Administrator') || $this->canAuthenticateCases());
    }

    public function canViewCaseAuthenticationQueue(): bool
    {
        return $this->canAuthenticateCases() || $this->canAccess('manage_cases');
    }

    /** @return list<string> */
    public function assignableRoles(): array
    {
        $roles = array_keys(config('barangay.roles', []));

        return $this->hasRole('Administrator')
            ? $roles
            : array_values(array_diff($roles, ['Administrator', 'Barangay Captain']));
    }

    public function canViewActivities(): bool
    {
        return $this->status === 'Active'
            && ($this->canAccess('view_cases') || $this->canAccess('manage_cases'));
    }

    public function casesCreated()
    {
        return $this->hasMany(CaseModel::class, 'created_by');
    }

    public function hearingMemberships()
    {
        return $this->belongsToMany(MediationSession::class, 'session_members');
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'can_manage_certificates' => 'boolean',
        ];
    }
}
