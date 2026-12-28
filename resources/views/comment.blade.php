@extends('layout')
@section('title',$title.' comment · AgroNAT')
@section('content')
<main class="workspace-shell discussion-page"><a href="{{ route('comments.index',[$comment->department,'date'=>$comment->board_date->format('Y-m-d')]) }}">← {{ $title }} discussion</a><h1>{{ $title }} · {{ $comment->board_date->format('d M Y') }}</h1>@if(session('status'))<div class="success-banner" role="status">{{ session('status') }}</div>@endif<x-comment-card :comment="$comment" /><x-comment-form :department="$comment->department" :date="$comment->board_date->format('Y-m-d')" /></main>
@endsection
