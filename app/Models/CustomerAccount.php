<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** A shopper's login. Never grants anything in the staff system. */
class CustomerAccount extends Authenticatable
{
    protected $fillable = ['name', 'phone', 'phone_key', 'password', 'avatar_path', 'address', 'thana', 'district', 'zone', 'active'];

    protected $attributes = ['active' => true];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed', 'active' => 'boolean'];

    public function favourites(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'customer_favourites');
    }

    /** What proves a session still belongs to the current password. */
    public function sessionStamp(): string
    {
        return hash('sha256', $this->password);
    }
}
