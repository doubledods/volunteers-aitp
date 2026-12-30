<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

class CreateSettingsTable extends Migration
{
    public function up()
    {
        Schema::create('settings', function (Blueprint $table)
        {
            $table->string('name')->primary();
            $table->string('value');
        });
    }

    public function down()
    {
        Schema::drop('settings');
    }
}
