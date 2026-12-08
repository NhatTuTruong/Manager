@extends('errors::minimal')

@section('title', 'Hệ thống đang bảo trì')
@section('code', '503')
@section('message')
    {{ config('app.name') }} tạm thời không khả dụng. Vui lòng quay lại sau.
@endsection
