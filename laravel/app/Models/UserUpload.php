<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserUpload extends Model
{
    protected $fillable = ['name', 'description'];
    
    // Uploads belong to a user
    public function user()
    {
        return $this->belongsTo('App\Models\User');
    }

    // Private folder new uploads are saved to (not web-accessible)
    public static function storageDirectory()
    {
        return storage_path('app/uploads');
    }

    // Folder uploads were saved to before they were made private. Nginx no
    // longer serves it directly; files left here are still found by path()
    // until they're moved (see docs/security-cleanup.md).
    public static function legacyDirectory()
    {
        return public_path('files/user');
    }

    // Full path to this upload on disk, or null if it's missing
    public function path()
    {
        $name = basename((string) $this->file);

        foreach([self::storageDirectory(), self::legacyDirectory()] as $directory)
        {
            $path = $directory . '/' . $name;

            if($name !== '' && is_file($path))
            {
                return $path;
            }
        }

        return null;
    }
}
