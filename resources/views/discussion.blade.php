@extends('layout')
@section('title',$title.' discussion · AgroNAT')
@section('content')
<main class="workspace-shell discussion-page"><a href="{{ route('board',['date'=>$date]) }}">← Daily board</a><h1>{{ $title }} discussion</h1><form method="get" class="discussion-date"><label>Board date<input type="date" name="date" value="{{ $date }}" required></label><button class="logout-button">Open</button></form>@if($errors->any())<p class="error-banner" role="alert">{{ $errors->first() }}</p>@endif<x-comment-form :department="$department" :date="$date" />@forelse($comments as $comment)<x-comment-card :comment="$comment" />@empty<p>No comments yet.</p>@endforelse<div class="pagination">{{ $comments->links() }}</div></main>
@endsection
