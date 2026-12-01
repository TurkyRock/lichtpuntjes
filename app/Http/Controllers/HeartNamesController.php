<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\PositiveMoment;
use Illuminate\Http\Request;
use App\Models\User;

class HeartNamesController extends Controller
{
    public function __invoke(Request $request, string $kind, int $id)
    {
        abort_unless($request->user()->is_admin, 403);
        $input = $request->validate(['page'=>'sometimes|integer|min:1|max:1000000']);
        if ($kind === 'artikel') {
            abort_unless(Article::visible()->whereKey($id)->exists(), 404);
            $table = 'user_article_likes';
            $target = 'article_id';
        } else {
            abort_unless(PositiveMoment::publicVisible()->whereKey($id)->exists(), 404);
            $table = 'moment_hearts';
            $target = 'moment_id';
        }

        $members = User::query()->with('profilePhoto')->join($table, 'users.id', '=', $table.'.user_id')
            ->where($table.'.'.$target, $id)->where('users.is_suspended', false)
            ->orderByDesc($table.'.created_at')->orderByDesc('users.id')
            ->simplePaginate(20, ['users.id','users.name','users.profile_photo_id','users.is_suspended'], 'page', $input['page'] ?? 1);

        return response()->json([
            'members'=>$members->getCollection()->map(fn(User $user)=>['name'=>$user->name,'photo'=>$user->avatarUrl()]),
            'next_page'=>$members->hasMorePages() ? $members->currentPage() + 1 : null,
        ])->header('Cache-Control', 'private, no-store');
    }
}
