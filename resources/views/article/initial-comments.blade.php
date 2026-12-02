<section id="comments" class="community-thread newspaper-community">
<h2>{{ $en?'Comments':'Reacties' }}</h2>
@if(session('site_reply_article'))@include('shared.site-mail-prompt',['mailKind'=>'replies'])@endif
@if(session('comment_status'))<p role="status">{{ session('comment_status') }}</p>@endif
@foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
@php
    $canReply = auth()->user()?->hasVerifiedEmail() && auth()->user()->community_accepted_at && !auth()->user()->is_suspended;
    $byParent = $initialComments->groupBy('parent_id');
    $visibleIds = $initialComments->keyBy('id');
    $roots = $initialComments->filter(fn($c) => !$c->parent_id || !$visibleIds->has($c->parent_id))->reverse();
    $target = $visibleIds->get((int)old('parent_id', request()->integer('reply_to')));
@endphp
@forelse($roots as $comment)
@include('article.thread-branch', ['depth' => 0])
@empty
<p>{{ $en?'No comments yet.':'Er zijn nog geen reacties.' }}</p>
@endforelse
@if(auth()->user()?->hasVerifiedEmail() && auth()->user()->community_accepted_at && !auth()->user()->is_suspended)
<form id="reply-form" method="post" action="/news/{{ $seoArticle->id }}/comments?lang={{ $locale }}">
@csrf
@if($target)
<input type="hidden" name="parent_id" value="{{ $target->id }}">
<p>{{ $en?'Reply to':'Antwoord op' }} <strong>{{ $target->user->name }}</strong> · <a href="{{ request()->fullUrlWithoutQuery(['reply_to']) }}#comments">{{ $en?'Cancel reply':'Antwoord annuleren' }}</a></p>
@endif
<label for="initial-comment">{{ $en?'Your comment':'Jouw reactie' }}</label>
<textarea id="initial-comment" name="body" minlength="3" maxlength="1000" required>{{ old('body') }}</textarea>
@include('community.comment-consent')
<button type="submit">{{ $en?'Submit comment':'Reactie versturen' }}</button>
</form>
@else
<a href="{{ auth()->check()?'/profiel':'/inloggen' }}?lang={{ $locale }}">{{ auth()->check()?($en?'Check your account to comment':'Controleer je account om te reageren'):($en?'Log in to comment':'Log in om te reageren') }}</a>
@endif
</section>
