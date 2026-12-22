<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\Privacy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        return view('profile', [
            'user' => $request->user(),
            'people' => User::where('is_active', true)->whereKeyNot($request->user()->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Who signs in my place while I am away. */
    public function substitute(Request $request)
    {
        $data = $request->validate([
            'substitute_id' => ['nullable', Rule::exists('users', 'id')->where('is_active', true), Rule::notIn([$request->user()->id])],
            'substitute_until' => 'nullable|required_with:substitute_id|date|after_or_equal:today',
        ]);
        $id = $data['substitute_id'] ?? null;
        $request->user()->forceFill(['substitute_id' => $id, 'substitute_until' => $id ? $data['substitute_until'] : null])->save();
        Audit::log('user.substitute_set', $request->user(), array_filter(['substitute' => $id, 'until' => $id ? $data['substitute_until'] : null]));

        return back()->with('status', __('ui.saved'));
    }

    public function privacy(Privacy $privacy)
    {
        return view('privacy', ['periods' => $privacy->periods()]);
    }

    public function data(Request $request, Privacy $privacy)
    {
        Audit::log('privacy.data_downloaded', $request->user());

        return response()->streamDownload(
            fn () => print (json_encode($privacy->export($request->user()), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)),
            'my-data.json', ['Content-Type' => 'application/json'],
        );
    }
}
