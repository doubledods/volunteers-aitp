<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Site options that admins change from the Settings page
class Setting extends Model
{
    protected $primaryKey = 'name';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['name', 'value'];

    // Off until an admin turns it on
    public static function loginLinksEnabled()
    {
        return optional(self::find('login_links'))->value === '1';
    }

    public static function setLoginLinks($enabled)
    {
        self::updateOrCreate(['name' => 'login_links'], ['value' => $enabled ? '1' : '0']);
    }

    // "Simplify mobile signup links". Off until an admin turns it on
    public static function simpleMobileSignup()
    {
        return optional(self::find('simple_mobile_signup'))->value === '1';
    }

    public static function setSimpleMobileSignup($enabled)
    {
        self::updateOrCreate(['name' => 'simple_mobile_signup'], ['value' => $enabled ? '1' : '0']);
    }

    // "One-tap account setup". Off until an admin turns it on
    public static function oneTapSetup()
    {
        return optional(self::find('one_tap_setup'))->value === '1';
    }

    public static function setOneTapSetup($enabled)
    {
        self::updateOrCreate(['name' => 'one_tap_setup'], ['value' => $enabled ? '1' : '0']);
    }

    // A blank or short INVITE_API_KEY counts as not set, and nothing can use it
    public static function inviteKeyIsSet()
    {
        return strlen((string) config('app.invite_api_key')) >= 32;
    }
}
