<article class="comment-item" style="margin-inline-start: {{ min($depth, 3) }}em">
<strong>{{ $comment->user->name }}</strong>
@if($depth && $parent = $visibleIds->get($comment->parent_id))
<small>↳ {{ $parent->user->name }}</small>
@endif
<p>{{ $comment->bodyFor() }}</p>
@if($canReply)<a href="{{ request()->fullUrlWithQuery(['reply_to' => $comment->id]) }}#reply-form">{{ $en?'Reply':'Beantwoorden' }}</a>@endif
</article>
@foreach($byParent->get($comment->id, []) as $child)
@include('article.thread-branch', ['comment' => $child, 'depth' => $depth + 1])
@endforeach
