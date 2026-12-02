<?php

namespace App\Http\Controllers;

use App\Support\{ReplyNotifications, StorySeo};
use Illuminate\Http\Request;

class ReplyNotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $locale = app()->getLocale();
        $seen = ReplyNotifications::seenAt($user);
        $comments = ReplyNotifications::comments($user)->with(['user', 'article'])->latest('approved_at')->latest('id')->limit(30)->get()
            ->map(fn ($comment) => [
                'name' => $comment->user->name,
                'body' => $comment->body,
                'context' => $comment->article->{$locale}['title'] ?? null,
                'url' => StorySeo::path($comment->article, $locale).'#comments',
                'date' => $comment->approved_at,
            ]);
        $moments = ReplyNotifications::moments($user)->with('user')->latest('approved_at')->latest('id')->limit(30)->get()
            ->map(fn ($reply) => [
                'name' => $reply->user->name,
                'body' => $reply->body,
                'context' => $locale === 'en' ? 'Your moment' : 'Jouw momentje',
                'url' => '/momentjes/'.$reply->moment_id.'/reacties?lang='.$locale.'#reacties',
                'date' => $reply->approved_at,
            ]);
        $notifications = $comments->toBase()->concat($moments)->sortByDesc('date')->take(30);

        return view('community.reply-notifications', compact('notifications', 'seen'));
    }

    public function read(Request $request)
    {
        $request->user()->forceFill(['reply_notifications_seen_at' => now()->toDateTimeString()])->save();

        return redirect('/profiel/reactiemeldingen?lang='.app()->getLocale());
    }
}
