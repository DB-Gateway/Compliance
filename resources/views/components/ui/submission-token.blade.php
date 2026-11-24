@php($token = old('submission_token'))
<input type="hidden" name="submission_token" value="{{ is_string($token) && \Illuminate\Support\Str::isUuid($token) ? $token : \Illuminate\Support\Str::uuid() }}">
