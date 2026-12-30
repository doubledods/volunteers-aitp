<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Http\Requests;
use App\Http\Controllers\Controller;

use App\Models\User;
use App\Models\UserUpload;
use App\Events\FileChanged;
use App\Models\Role;
use App\Models\UserData;
use App\Models\UserRole;

class AdminController extends Controller
{
    // All profile functions require admin authentication
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('admin');
        $this->middleware('bindings');
    }

    // List of users
    function userList(Request $request)
    {
        $search = $request->query('search');
        $roleId = $request->query('role');

        if ($request->query('no_password'))
        {
            $users = User::where('has_password', false)
                ->when($roleId, function($query) use($roleId)
                {
                    $query->whereHas('roles', function($query) use($roleId) { $query->where('role_id', '=', $roleId); });
                })
                ->when($search, function($query) use($search)
                {
                    $query->where(function($query) use($search)
                    {
                        $query->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%");
                    });
                })
                ->paginate(100);
        }
        else if (!empty($search) and !empty($roleId))
        {
            $users = User::whereHas('roles', function($query) use($roleId)
            {
                $query->where('role_id','=', $roleId);
            })
            ->where(function($query) use($search)
            {
                $query->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%");
            })->paginate(100);
        }
        else if (!empty($search) and empty($roleId))
        {
            if(is_numeric($search))
            {
                $users = [User::find($search)];
            }
            else
            {
                $users = User::where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")->paginate(100);
            }
        }
        else if (empty($search) and !empty($roleId))
        {
            $users = User::whereHas('roles', function($query) use($roleId)
            {
                $query->where('role_id','=', $roleId);
            })->paginate(100);
        }
        else
        {
            $users = User::paginate(100);
        }

        return view('pages/admin/user-list', compact('users'));
    }

    // View an indivual user profile
    function userProfile(User $user)
    {
        $roles = Role::get();
        $roleNames = [];

        foreach($roles as $role)
        {
            $roleNames[$role->name] = $role->name;
        }

        // Shifts this user is signed up for (same lists as their own "Your Shifts" page)
        $today = date('Y-m-d');

        $upcoming = $user->slots()->where('start_date', '>=', $today)
                                    ->orderBy('start_date', 'asc')
                                    ->orderBy('start_time', 'asc')->get();

        $past = $user->slots()->where('start_date', '<', $today)
                                ->orderBy('start_date', 'desc')
                                ->orderBy('start_time', 'desc')->get();

        return view('pages/admin/user-profile', compact('user', 'roleNames', 'upcoming', 'past'));
    }

    // View an individual user profile
    function userProfileEdit(User $user)
    {
        $roles = Role::get();
        $roleNames = [];

        foreach($roles as $role)
        {
            $roleNames[$role->name] = $role->name;
        }

        return view('pages/admin/edit-user-profile', compact('user', 'roleNames'));
    }

    // Update information about a user
    function userEdit(User $user, Request $request)
    {
        $roles = $request->get('roles');

        if($roles)
        {
            UserRole::clear($user);
            UserRole::assign($user, $roles);
        }

        return;
    }

    // Update user, userData, userRole
    function userProfileUpdate(User $user, Request $request)
    {
        $inputs = request()->all();
        $roles = $request->get('roles');

        if($roles)
        {
            UserRole::clear($user);
            UserRole::assign($user, $roles);
        }

        $user->update(request()->only('name', 'email'));
        $user->save();
        
        foreach ($inputs as $key => $value)
            if($inputs[$key] == '') {
                $inputs[$key] = null;
            }

        $userData = $user->data;

        //make sure user data exists
        if(isset($userData))
        {
            $userData->fill($inputs);
            $userData->save();
        }
        else
        {
            $userData = new UserData();
            $userData->user_id = $user->id;
            $userData->fill($inputs);
            $userData->save();
        }

        $request->session()->flash('success', 'User '.$user->email.' has been updated');
        return redirect('/user/' . $user->id );
    }


    // Show a confirmation page before deleting a user
    function userDeleteForm(User $user)
    {
        return view('pages/admin/user-delete', compact('user'));
    }

    // Delete a user
    function userDelete(User $user, Request $request)
    {
        $email = $user->email;

        try
        {
            $user->delete();
        }
        catch (\Illuminate\Database\QueryException $exception)
        {
            $request->session()->flash('error', 'Unable to delete ' . $email . ' — they are still referenced elsewhere in the system (for example, as the reviewer on a file someone else uploaded). Reassign or clear that reference first.');
            return redirect('/user/' . $user->id);
        }

        $request->session()->flash('success', $email . ' has been deleted.');
        return redirect('/users');
    }

    // List of uploaded files
    function uploadList()
    {
        $uploads = UserUpload::paginate(100);
        return view('pages/admin/upload-list', compact('uploads'));
    }

    // Update information about an uploaded file
    function uploadEdit(UserUpload $upload, Request $request)
    {
        $upload->status = $request->get('status');
        $upload->save();

        // A map of statuses to user roles
        $statusMap =
        [
            'approved-medical' => 'medical',
            'approved-fire' => 'fire',
            'approved-ranger' => 'ranger'
        ];

        // If an admin sets an uploaded document to be approved
        if(isset($statusMap[$upload->status]))
        {
            // Assign them to their approved role
            UserRole::assign($upload->user, $statusMap[$upload->status]);
        }

        event(new FileChanged($upload));

        return;
    }
}
