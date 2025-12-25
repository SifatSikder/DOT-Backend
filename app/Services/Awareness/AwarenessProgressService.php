<?php

namespace App\Services\Awareness;

use App\Models\AwarenessEnrollment;

class AwarenessProgressService
{
    public static function updateProgress(AwarenessEnrollment $enrollment, string $topicId, int $lessonIndex, $awareness, $lesson = null, ?int $score = null, bool $wasAlreadyCompleted = false, ?array $submissions = null): AwarenessEnrollment {
        
        $courseData = $enrollment->course_data;
        $topicsData = $enrollment->topics_data;
        $lessonsData = $enrollment->lessons_data;

        $lessonsData[$lessonIndex]['completed'] = true;
        $lessonsData[$lessonIndex]['completed_at'] = now()->toISOString();
        if ($score !== null) $lessonsData[$lessonIndex]['score'] = $score;
        
        if ($submissions && isset($lessonsData[$lessonIndex]['questions']) && is_array($lessonsData[$lessonIndex]['questions'])) {
            foreach ($lessonsData[$lessonIndex]['questions'] as &$questionData) {
                $questionId = $questionData['id'];
                if (isset($submissions[$questionId])) {
                    $questionData['user_answer'] = $submissions[$questionId]['user_answer'];
                    $questionData['correct'] = $submissions[$questionId]['is_correct'];
                }
            }
        }

        if (!$wasAlreadyCompleted) {
            $topicIndex = self::findTopicIndex($topicsData, $topicId);
            if ($topicIndex !== null) {
                $currentTopicCompleted = $topicsData[$topicIndex]['completed_lessons'];
                $totalTopicLessons = $topicsData[$topicIndex]['total_lessons'];
                if ($currentTopicCompleted < $totalTopicLessons) $topicsData[$topicIndex]['completed_lessons']++;
            }

            $currentCourseCompleted = $courseData['completed_lessons'];
            $totalCourseLessons = $courseData['total_lessons'];
            if ($currentCourseCompleted < $totalCourseLessons) $courseData['completed_lessons']++;

            $completionPercentage = $totalCourseLessons > 0 ? round(($courseData['completed_lessons'] / $totalCourseLessons) * 100, 2): 0;
            $courseData['completion_percentage'] = min($completionPercentage, 100);

            if ($lessonIndex + 1 < count($lessonsData)) $lessonsData[$lessonIndex + 1]['readable'] = true;
        }

        $certificate_eligibility = self::calculateCertificateEligibility($awareness, $courseData, $lesson, $lessonsData, $lessonIndex);
        $courseData['certificate_eligibility'] = $certificate_eligibility;
        if ($awareness->lock_type !== 'certificate') $courseData['certificate_locked'] = false;
        else if ($certificate_eligibility) $courseData['certificate_locked'] = true;

        $enrollment->lessons_data = $lessonsData;
        $enrollment->topics_data = $topicsData;
        $enrollment->course_data = $courseData;
        $enrollment->save();
        return $enrollment->fresh();
    }

    private static function findTopicIndex(array $topicsData, string $topicId): ?int
    {
        foreach ($topicsData as $index => $topicData) {
            if ($topicData['id'] == $topicId) return $index;
        }
        return null;
    }

private static function calculateCertificateEligibility($awareness, array $courseData, $lesson, array $lessonsData, int $lessonIndex): bool {
    // Course must issue certificates
    if ($awareness->issue_certificate !== '1') return false;
    
    // Course must be 100% complete
    if ((int)$courseData['completion_percentage'] !== 100) return false;

    // Check if this specific lesson being completed is a final exam
    if ($lesson && $lesson->lesson_type === 'final_exam') {
        $examScore = $lessonsData[$lessonIndex]['score'] ?? 0;
        return $examScore >= 80;
    }

    // For courses with final exams, check if ANY final exam in the course has been passed
    foreach ($lessonsData as $lessonData) {
        if (isset($lessonData['lesson_type']) && $lessonData['lesson_type'] === 'final_exam') {
            $examScore = $lessonData['score'] ?? 0;
            return $examScore >= 80;
        }
    }

    // For courses without final exams, certificate is eligible when 100% complete
    return true;
}

    public static function findLessonIndex(array $lessonsData, string $topicId, string $lessonId): ?int
    {
        foreach ($lessonsData as $index => $lessonData) {
            if ($lessonData['lesson_id'] == $lessonId && $lessonData['topic_id'] == $topicId) return $index;
        }
        return null;
    }
}
