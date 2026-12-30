<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Requests;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

use App\Http\Requests\ProfileRequest;
use App\Http\Requests\UploadRequest;

use App\Models\User;
use App\Models\UserData;
use App\Models\UserUpload;
use App\Events\FileUploaded;

class ProfileController extends Controller
{
    // All profile functions require authentication
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('bindings');
    }
    
    // View your profile
    function view()
    {
        $user = Auth::user();
        // Shifts this user is signed up for (same lists as the "Your Shifts" menu page)
        $today = Carbon::now()->format('Y-m-d');

        $upcoming = $user->slots()->where('start_date', '>=', $today)
                                    ->orderBy('start_date', 'asc')
                                    ->orderBy('start_time', 'asc')->get();

        $past = $user->slots()->where('start_date', '<', $today)
                                ->orderBy('start_date', 'desc')
                                ->orderBy('start_time', 'desc')->get();

        return view('pages/profile/view', compact('user', 'upcoming', 'past'));
    }

    // View a list of your shifts
    function shifts()
    {
        $user = Auth::user();
        $upcoming = $user->slots()->where('start_date', '>=', Carbon::now()->format('Y-m-d'))
                                    ->orderBy('start_date', 'asc')
                                    ->orderBy('start_time', 'asc')->get();

        $past = $user->slots()->where('start_date', '<', Carbon::now()->format('Y-m-d'))
                                ->orderBy('start_date', 'desc')
                                ->orderBy('start_time', 'desc')->get();

        return view('pages/profile/shifts', compact('user', 'upcoming', 'past'));
    }

    // View page to edit your profile
    function editForm()
    {
        $user = Auth::user();
        return view('pages/profile/edit', compact('user'));
    }

    function dataForm()
    {
        $user = Auth::user();
        return view('pages/profile/edit-data', compact('user'));
    }

    function passwordForm()
    {
        $user = Auth::user();
        return view('pages/profile/edit-password', compact('user'));
    }


    // Handle editing profiles
    function edit(ProfileRequest $request)
    {
        $input = $request->all();
        $user = Auth::user();

        if(!$user->has_password && in_array($input['type'], ['account', 'password']) && !$user->recentlyUsedLoginLink())
        {
            if(\App\Models\Setting::loginLinksEnabled())
            {
                $request->session()->flash('error', "For your security, open a new login link first, then make this change within 30 minutes.");
                return redirect('/login/link');
            }

            $request->session()->flash('error', "Your account has no password yet. Set one here first.");
            return redirect('/forgot');
        }

        if($input['type'] == 'account')
        {
            $user->name = $input['name'];
            $user->email = $input['email'];
            $user->save();
        }
        elseif($input['type'] == 'password')
        {
            $user->password = bcrypt($input['new_password']);
            $user->has_password = true;
            $user->save();
        }
        elseif($input['type'] == 'data')
        {
            // Remove empty inputs
            $input = array_filter($input);

            // Create new row in user data if none exists
            if(is_null($user->data))
            {
                $data = new UserData();
                $data->user_id = $user->id;
                $data->save();

                $data->update($input);
            }
            else
            {
                $user->data->update($input);
            }

            // The last step of registering: go and pick a shift, once
            if($request->session()->pull('just_registered'))
            {
                $request->session()->flash('success', ['title' => "You're all set!", 'message' => 'Your details are saved. Now pick a shift.']);
                return $this->redirectAfterLogin($request);
            }
        }

        $request->session()->flash('success', 'Your profile was updated.');
        return redirect('/profile');
    }

    // View page to upload a file
    function uploadForm()
    {
        $user = Auth::user();
        return view('pages/profile/upload', compact('user'));
    }

    // Handle uploading files
    function upload(UploadRequest $request)
    {
        $user = Auth::user();

        // If this user already has at least 5 pending uploads, tell them to wait
        if($user->uploads->where('status', 'pending')->count() >= 5)
        {
            $request->session()->flash('error', "You've already uploaded 5 files. Please wait for an admin to review them before uploading more.");
            return redirect('/profile');
        }
        
        // Uploads are stored outside public/ (storage/app/uploads) so they can
        // only be reached through uploadFile() below, which checks who's asking
        $uploaded = $request->file('file');

        // Sanitize the original name, but take the extension from the file's
        // actual contents (validated in UploadRequest), not from the client
        $baseName = preg_replace('/[^a-z0-9-_]/i', '', pathinfo($uploaded->getClientOriginalName(), PATHINFO_FILENAME));
        $fileName = time() . '-' . $baseName . '.' . $uploaded->extension();

        $uploaded->move(UserUpload::storageDirectory(), $fileName);

        // Create a new user upload
        $upload = new UserUpload(); 
        $upload->file = $fileName;
        $upload->status = 'pending';
        $upload->user_id = $user->id;
        $upload->save();

        // Save additional form data
        $input = $request->all();
        $upload->update($input);

        event(new FileUploaded($upload));

        $request->session()->flash('success', 'Your file was uploaded.');
        return redirect('/profile');
    }

    // Serve an uploaded file to its owner or an admin
    function uploadFile(UserUpload $upload)
    {
        $user = Auth::user();

        if($upload->user_id != $user->id && !$user->hasRole('admin'))
        {
            abort(403);
        }

        $path = $upload->path();

        if(is_null($path))
        {
            abort(404);
        }

        // Images and PDFs open in the browser; anything else (only possible for
        // files uploaded before validation existed) is forced to download so it
        // can't run as a page on this site
        $inline = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];
        $mime = mime_content_type($path);
        $headers = ['X-Content-Type-Options' => 'nosniff'];

        if(in_array($mime, $inline))
        {
            return response()->file($path, $headers + ['Content-Type' => $mime]);
        }

        return response()->download($path, $upload->file, $headers);
    }
}
