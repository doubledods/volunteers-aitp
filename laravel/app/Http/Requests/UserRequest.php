<?php

namespace App\Http\Requests;

use App\Http\Requests\Request;
use App\Models\Setting;

class UserRequest extends Request
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     * Dynamically apply rules based on what type of request is being made
     * 
     * @return array
     */
    public function rules()
    {
        switch(Request::route()->uri())
        {
            case "login":
                $rules =
                [
                    'name' => 'required|min:3|account',
                    'password' => 'required|min:8|hashed',
                ];
            break;

            case "register":
                $rules =
                [
                    'name' => 'required|min:3|unique:users',
                    'email' => 'required|email|unique:users',
                    'password' => Setting::loginLinksEnabled()
                        ? 'required_with:password_confirmation|nullable|min:8|confirmed'
                        : 'required|min:8|confirmed',
                    'invite' => 'required',
                ];
            break;

            case "forgot/{token}":
                $rules =
                [
                    'password' => 'required|min:8|confirmed',
                ];
            break;

            // for users/{user}/edit and users/profile
            default:
                $rules = [];
            break;
        }

        return $rules;
    }
}
