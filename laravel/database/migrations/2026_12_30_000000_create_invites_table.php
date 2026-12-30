<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

class CreateInvitesTable extends Migration
{
    public function up()
    {
        Schema::create('invites', function (Blueprint $table)
        {
            $table->increments('id');
            // Not unique: replaced invites are kept for a while, so that an old
            // link can still say "expired" and send a new one
            $table->string('email')->index();
            // Cleared once the invite is used or replaced
            $table->string('full_name')->nullable();
            $table->string('display_name')->nullable();
            $table->string('phone')->nullable();
            // SHA-256 of the token in the link; the token itself is never stored
            $table->string('token', 64)->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('replaced_at')->nullable();
            $table->timestamp('used_at')->nullable();
            // The account this invite created
            $table->integer('user_id')->unsigned()->nullable();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::drop('invites');
    }
}
