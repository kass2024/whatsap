@extends('layouts.legal')

@section('title', 'Support')
@section('heading', 'App Support')
@section('lead', 'Help for Parrot Canada staff using Parrot Support.')
@section('description', 'Support information for the Parrot Support staff app.')

@section('content')
    <p>
        <strong>Parrot Support</strong> is the staff inbox for WhatsApp conversations
        with Parrot Canada Visa Consultant. It is for authorized employees only.
    </p>

    <h2>Sign in</h2>
    <p>
        Use the same HQ email or username and password you use for the staff inbox.
        If you cannot sign in, contact your administrator.
    </p>

    <h2>Contact</h2>
    <p>
        Email: <a href="mailto:infos@visaconsultantcanada.com">infos@visaconsultantcanada.com</a><br>
        Website: <a href="https://www.visaconsultantcanada.com">www.visaconsultantcanada.com</a><br>
        Privacy Policy: <a href="{{ url('/privacy') }}">whatsapp.parrotcanada.site/privacy</a>
    </p>

    <h2>Customers</h2>
    <p>
        Customers should continue to message the Parrot Canada WhatsApp support number.
        This page is for staff using the Parrot Support app.
    </p>
@endsection
