@props(['comment'])
<article class="comment-card" id="comment-{{ $comment->id }}"><div><strong>{{ $comment->author->name }}</strong><time datetime="{{ $comment->created_at->toIso8601String() }}">{{ $comment->created_at->format('d M H:i') }}</time></div><p>{{ $comment->body }}</p></article>
