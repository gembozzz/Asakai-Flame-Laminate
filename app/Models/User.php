<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasRoles;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'nip',
        'email',
        'password',
        'role',
        'photo',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function workAccidents()
    {
        return $this->hasMany(WorkAccident::class, 'user_id');
    }

    public function prodAchievs()
    {
        return $this->hasMany(ProdAchiev::class, 'user_id');
    }

    public function internalRejects()
    {
        return $this->hasMany(InternalReject::class, 'user_id');
    }

    public function outflowDefects()
    {
        return $this->hasMany(OutflowDefect::class, 'user_id');
    }

    protected function firstName(): Attribute
    {
        return Attribute::get(fn() => explode(' ', trim($this->name), 2)[0]);
    }

    protected function lastName(): Attribute
    {
        return Attribute::get(fn() => explode(' ', trim($this->name), 2)[1] ?? '-');
    }
}
