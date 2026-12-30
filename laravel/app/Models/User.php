<?php

namespace App\Models;

use App\Events\AccountChanged;
use Illuminate\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;

class User extends Model implements AuthenticatableContract, AuthorizableContract
{
    use Authenticatable, Authorizable;

    /**
     * The database table used by the model.
     *
     * @var string
     */
    protected $table = 'users';

    protected $fillable = ['name', 'email', 'password'];
    protected $casts = [
        'reset_time' => 'datetime',
        'login_token_expires_at' => 'datetime',
        'has_password' => 'boolean',
    ];

    protected $hidden = ['login_token', 'login_code'];

    protected static function booted()
    {
        // A login link already sent out must stop working once the email
        // address or password changes
        static::updating(function (User $user)
        {
            if($user->isDirty(['email', 'password']))
            {
                $user->login_token = null;
                $user->login_token_expires_at = null;
                $user->login_code = null;
            }
        });

        // Other records are often matched on these, so let the coordinator know.
        // This covers every way of changing them, for users and admins.
        static::updated(function (User $user)
        {
            $old = [];

            foreach(['name', 'email'] as $field)
            {
                if($user->wasChanged($field))
                {
                    $old[$field] = $user->getOriginal($field);
                }
            }

            if($old)
            {
                event(new AccountChanged($user, $old, Auth::user()));
            }
        });
    }

    // Accounts without a password confirm it's really them by having logged in
    // through an emailed link (or registered) within the last 30 minutes
    public function recentlyUsedLoginLink()
    {
        $login = session('link_login');

        return $login && $login['user'] === $this->id && time() - $login['at'] < 1800;
    }

    // Users have roles
    public function roles()
    {
        return $this->hasMany('App\Models\UserRole');
    }

    // Helper function to check if a user has a role
    public function hasRole($role)
    {
        $userRoles = $this->roles;

        foreach($userRoles as $userRole)
        {
            if($userRole->role->name == $role)
            {
                return true;
            }
        }

        return false;
    }

    // Helper function to get the names of all roles this user has
    public function getRoleNames($options = [])
    {
        $roleNames = [];

        foreach($this->roles as $role)
        {
            // Check if a formatting option was passed
            if(isset($options['format']) && function_exists($options['format']))
            {
                $roleNames[] = call_user_func($options['format'], $role->role->name);
            }
            else
            {
                $roleNames[] = $role->role->name;
            }
        }

        return $roleNames;
    }

    // Users can have user data
    public function data()
    {
        return $this->hasOne('App\Models\UserData');
    }

    // Users can have uploads
    public function uploads()
    {
        return $this->hasMany('App\Models\UserUpload');
    }

    // Users can sign up for slots
    public function slots()
    {
        return $this->hasMany('App\Models\Slot');
    }
}
