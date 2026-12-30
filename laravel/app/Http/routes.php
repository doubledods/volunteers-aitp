<?php

/*
|--------------------------------------------------------------------------
| Application Routes
|--------------------------------------------------------------------------
|
| Here is where you can register all of the routes for an application.
| It's a breeze. Simply tell Laravel the URIs it should respond to
| and give it the controller to call when that URI is requested.
|
*/

// Basic pages
Route::get('/', 'PageController@home');
Route::get('/about', 'PageController@view');

// Public roster pages (no login required)
Route::get('/roster', 'RosterController@index');
Route::get('/roster/{slug}', 'RosterController@show');

// User authentication routes
Route::get('/register', 'PageController@view');
Route::get('/login', 'PageController@view');
Route::get('/logout', 'UserController@logout');

Route::post('/register', 'UserController@create');
Route::post('/login', 'UserController@login')->middleware(\App\Http\Middleware\ThrottleLogins::class);

// Passwordless login by emailed link
Route::get('/login/link', 'LoginLinkController@requestForm');
Route::post('/login/link', 'LoginLinkController@send');
Route::get('/login/code', 'LoginLinkController@codeForm');
Route::post('/login/code', 'LoginLinkController@code');
Route::get('/login/link/{token}', 'LoginLinkController@confirm');
Route::post('/login/link/{token}', 'LoginLinkController@login');

// One-tap account setup, from a personal link in the acceptance email
Route::get('/welcome/{token}', 'WelcomeController@show');
Route::post('/welcome/{token}', 'WelcomeController@finish');
Route::post('/welcome/{token}/renew', 'WelcomeController@renew');

// n8n creates those links here (Authorization: Bearer INVITE_API_KEY)
Route::post('/api/v1/invites', 'InviteAPIController@create');

Route::get('/forgot', 'PageController@view');
Route::post('/forgot', 'UserController@forgotPassword');
Route::get('/forgot/{token}', 'UserController@verifyToken');
Route::post('/forgot/{token}', 'UserController@changePassword');



// Event routes
Route::get('/event', 'EventController@createForm');
Route::post('/event', 'EventController@create');

Route::get('/event/{event}/edit', 'EventController@editForm');
Route::post('/event/{event}/edit', 'EventController@edit');

Route::get('/event/{event}/delete', 'EventController@deleteForm');
Route::post('/event/{event}/delete', 'EventController@delete');

Route::get('/event/{event}/clone', 'EventController@cloneForm');
Route::post('/event/{event}/clone', 'EventController@cloneEvent');

Route::get('/event/{event}', 'EventController@view');

Route::get('/event/{event}/review','EventController@review');


// Department routes
Route::get('/event/{event}/departments', 'DepartmentController@listDepartments');
Route::get('/event/{event}/department/create', 'DepartmentController@createForm');
Route::post('/department', 'DepartmentController@create');

Route::get('/department/{department}/edit', 'DepartmentController@editForm');
Route::post('/department/{department}/edit', 'DepartmentController@edit');

Route::get('/department/{department}/delete', 'DepartmentController@deleteForm');
Route::post('/department/{department}/delete', 'DepartmentController@delete');


// Shift routes
Route::get('/event/{event}/shifts', 'ShiftController@listShifts');
Route::get('/event/{event}/shift/create', 'ShiftController@createForm');
Route::post('/shift', 'ShiftController@create');

Route::get('/shift/{shift}/edit', 'ShiftController@editForm');
Route::post('/shift/{shift}/edit', 'ShiftController@edit');

Route::get('/shift/{shift}/delete', 'ShiftController@deleteForm');
Route::post('/shift/{shift}/delete', 'ShiftController@delete');


// Schedule routes
Route::get('/event/{event}/schedule/create', 'ScheduleController@createForm');
Route::post('/schedule', 'ScheduleController@create');

Route::get('/schedule/{schedule}/edit', 'ScheduleController@editForm');
Route::post('/schedule/{schedule}/edit', 'ScheduleController@edit');

Route::get('/schedule/{schedule}/delete', 'ScheduleController@deleteForm');
Route::post('/schedule/{schedule}/delete', 'ScheduleController@delete');

Route::get('/slot/{slot}/view', 'SlotController@view');
Route::post('/slot/{slot}/take', 'SlotController@take');
Route::post('/slot/{slot}/release', 'SlotController@release');

// Routes for Admins / Deparment Leads
Route::group(['middleware' => ['auth', 'lead']], function()
{
    Route::post('/slot/{slot}/edit','SlotController@edit');
    Route::post('/slot/{slot}/adminRelease', 'SlotController@adminRelease');
    Route::post('/slot/{slot}/adminAssign', 'SlotController@adminAssign');
});

// User profile routes
Route::get('/profile', 'ProfileController@view');
Route::get('/profile/shifts', 'ProfileController@shifts');

Route::get('/profile/edit', 'ProfileController@editForm');
Route::get('/profile/data/edit', 'ProfileController@dataForm');
Route::get('/profile/password/edit', 'ProfileController@passwordForm');
Route::post('/profile/edit', 'ProfileController@edit');

Route::get('/profile/upload', 'ProfileController@uploadForm');
Route::post('/profile/upload', 'ProfileController@upload');
Route::get('/upload/{upload}/file', 'ProfileController@uploadFile');


// Site settings
Route::group(['middleware' => ['auth', 'admin']], function()
{
    Route::get('/settings', 'SettingsController@index');
    Route::post('/settings', 'SettingsController@update');
    Route::post('/settings/mobile-signup', 'SettingsController@updateMobileSignup');
    Route::post('/settings/one-tap', 'SettingsController@updateOneTapSetup');
    Route::get('/invites', 'InviteController@index');
    Route::post('/invites/{id}/cancel', 'InviteController@cancel');
});

// Admin routes
Route::get('/user/{user}/edit', 'AdminController@userProfileEdit');
Route::get('/users', 'AdminController@userList');
Route::get('/user/{user}', 'AdminController@userProfile');
Route::post('/user/{user}/update', 'AdminController@userProfileUpdate');

Route::get('/user/{user}/delete', 'AdminController@userDeleteForm');   // added
Route::post('/user/{user}/delete', 'AdminController@userDelete');       // added

Route::get('/uploads', 'AdminController@uploadList');
Route::post('/upload/{upload}/edit', 'AdminController@uploadEdit');

Route::get('/roles', 'RoleController@index');
Route::post('/roles', 'RoleController@create');
Route::post('/role/{role}/delete', 'RoleController@delete');

Route::get('/approvals', 'ApprovalController@index');
Route::post('/approvals/tag-list', 'ApprovalController@tagList');
Route::post('/approvals/tag', 'ApprovalController@tagUser');
Route::post('/approvals/untag', 'ApprovalController@untagUser');

Route::get('/reports', 'ReportController@reportList');
Route::post('/report/users', 'ReportController@searchUsers');
Route::post('/report/departments', 'ReportController@getDepartments');
Route::post('/report/days', 'ReportController@getDays');
Route::post('/report/generate', 'ReportController@generateReport');

// API routes
Route::group(['middleware' => ['auth', 'lead']], function()
{
    Route::get('/v1/profile', 'APIController@profile');
    Route::get('/v1/events', 'APIController@events');
    Route::get('/v1/event/{id}/departments', 'APIController@departments');
    Route::get('/v1/event/{id}/roles', 'APIController@roles');
    Route::get('/v1/event/{id}/shifts', 'APIController@shifts');
    Route::post('/v1/shift/{id}', 'APIController@updateShift');
});