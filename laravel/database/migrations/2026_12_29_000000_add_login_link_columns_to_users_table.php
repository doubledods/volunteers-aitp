<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

class AddLoginLinkColumnsToUsersTable extends Migration
{
    public function up()
    {
        Schema::table('users', function (Blueprint $table)
        {
            // SHA-256 of the emailed token; the token itself is never stored
            $table->string('login_token', 64)->nullable()->unique();
            $table->timestamp('login_token_expires_at')->nullable();
            // Keyed hash of the 6-digit code sent with the link, and the number
            // of guesses made at it. Both share the link's expiry.
            $table->string('login_code', 64)->nullable();
            $table->unsignedTinyInteger('login_code_attempts')->default(0);
            // False for people who registered without choosing a password
            $table->boolean('has_password')->default(true);
        });
    }

    public function down()
    {
        Schema::table('users', function (Blueprint $table)
        {
            $table->dropUnique(['login_token']);
            $table->dropColumn(['login_token', 'login_token_expires_at', 'login_code', 'login_code_attempts', 'has_password']);
        });
    }
}
