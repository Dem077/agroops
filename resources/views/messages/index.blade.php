@extends('layout')
@section('title','Chats · AgroNAT')
@section('content')
<main class="messenger messenger-inbox">
    <x-chat-sidebar :conversations="$conversations" :people="$people"/>
    <section class="chat-welcome"><div class="chat-welcome-icon"><x-chat-icon name="chat"/></div><h2>Keep your team connected</h2><p>Send a direct message, share a file, or bring everyone together in a group.</p><button type="button" class="primary-button" data-new-chat>Start a conversation</button><small>Private to the people in each conversation.</small></section>
</main>
@endsection
