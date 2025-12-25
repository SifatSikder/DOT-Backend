<?php

namespace App\Services\Awareness;

class AwarenessQuizService
{
    public static function calculateQuizScore(array $submittedQuestions, $dbQuestions): array
    {
        $totalQuestions = count($dbQuestions);
        $correctAnswers = 0;
        $submissions = [];

        foreach ($submittedQuestions as $submittedQuestion) {
            $questionId = $submittedQuestion['_id'];
            $userAnswer = $submittedQuestion['answer'];

            $dbQuestion = $dbQuestions->firstWhere('_id', $questionId);
            if ($dbQuestion) {
                $isCorrect = $userAnswer == $dbQuestion->answer;
                if ($isCorrect) $correctAnswers++;
                $submissions[$questionId] = [ 'user_answer' => $userAnswer, 'is_correct' => $isCorrect];
            }
        }
        $score = $totalQuestions > 0 ? round(($correctAnswers / $totalQuestions) * 100, 2) : 0;
        return ['score' => $score,'submissions' => $submissions];
    }
}
