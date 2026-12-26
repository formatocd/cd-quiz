<?php

namespace App\Policies;

use App\Models\Quiz;
use App\Models\User;

class QuizPolicy
{
    public function view(User $user, Quiz $quiz): bool
    {
        if ($user->id === $quiz->user_id || $user->isSuperAdmin()) {
            return true;
        }

        return $quiz->isPublished() && $quiz->isPublic();
    }

    public function update(User $user, Quiz $quiz): bool
    {
        return $user->id === $quiz->user_id;
    }

    public function delete(User $user, Quiz $quiz): bool
    {
        return $user->id === $quiz->user_id || $user->isSuperAdmin();
    }

    public function duplicate(User $user, Quiz $quiz): bool
    {
        return $this->view($user, $quiz);
    }

    public function export(User $user, Quiz $quiz): bool
    {
        return $this->view($user, $quiz);
    }

    public function host(User $user, Quiz $quiz): bool
    {
        if (! $quiz->isPublished()) {
            return false;
        }

        return $user->id === $quiz->user_id || $quiz->isPublic();
    }
}
