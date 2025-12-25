<?php

namespace App\Interfaces\Admin\AwarenessManagement;

use Illuminate\Http\Request;

interface AwarenessTopicLessonQuestionRepositoryInterface
{
    public function createOrUpdate(Request $request, string $awarenessId, string $topicId, string $lessonId): array;
    public function delete(Request $request, string $awarenessId, string $topicId, string $lessonId, string $questionId): array;
}