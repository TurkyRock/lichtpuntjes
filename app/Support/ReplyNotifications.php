<?php

namespace App\Support;

use App\Models\{Comment, MomentReply, User};
use Illuminate\Database\Eloquent\Builder;

class ReplyNotifications
{
    public static function comments(User $user): Builder
    {
        return Comment::visible()->where('user_id', '!=', $user->id)
            ->whereNotNull('approved_at')->whereHas('article', fn ($article) => $article->visible())
            ->where(fn ($query) => $query
                ->whereHas('parent', fn ($parent) => $parent->visible()->where('user_id', $user->id))
                ->orWhere(fn ($root) => $root->whereNull('parent_id')->whereHas('article',
                    fn ($article) => $article->where('origin', 'community')->where('author_id', $user->id))));
    }

    public static function moments(User $user): Builder
    {
        return MomentReply::visible()->where('user_id', '!=', $user->id)->whereNotNull('approved_at')
            ->whereHas('moment', fn ($moment) => $moment->publicVisible()->where('user_id', $user->id));
    }

    public static function hasUnread(User $user): bool
    {
        if ($user->is_suspended) return false;
        $seen = self::seenAt($user);

        return self::comments($user)->where('approved_at', '>', $seen)->exists()
            || self::moments($user)->where('approved_at', '>', $seen)->exists();
    }

    public static function seenAt(User $user): string
    {
        return $user->reply_notifications_seen_at ?? $user->created_at?->toDateTimeString() ?? '1970-01-01 00:00:00';
    }
}
