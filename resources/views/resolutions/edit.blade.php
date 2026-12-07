@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl space-y-4">
    @include('layouts.module-header', ['title' => 'Update resolution'])
    @include('resolutions._form', ['resolution' => $resolution])
</div>
@endsection
