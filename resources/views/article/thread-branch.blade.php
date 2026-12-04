<article class="comment-item" style="margin-inline-start: {{ min($depth, 3) }}em">
<div class="comment-author">
@if($avatar = $comment->user->avatarUrl())
<img class="comment-avatar" src="{{ $avatar }}" width="36" height="36" loading="lazy" alt="">
@endif
<strong>{{ $comment->user->name }}</strong>
</div>
@if($depth && $parent = $visibleIds->get($comment->parent_id))
<small>↳ {{ $parent->user->name }}</small>
@endif
<p>{{ $comment->bodyFor() }}</p>
@if($canReply)<a href="{{ request()->fullUrlWithQuery(['reply_to' => $comment->id]) }}#reply-form">{{ $en?'Reply':'Beantwoorden' }}</a>@endif
</article>
@foreach($byParent->get($comment->id, []) as $child)
@include('article.thread-branch', ['comment' => $child, 'depth' => $depth + 1])
@endforeach
