<?php

namespace App\Services\Awareness;

use App\Models\Awareness;
use App\Models\User;
use App\Models\AwarenessEnrollment;
use App\Models\AwarenessTopic;
use App\Models\AwarenessTopicLesson;
use App\Models\AwarenessTopicLessonQuestion;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;

class AwarenessEnrollmentUpdateService
{
    public static function findCourseEnrollments(string $awarenessId): Collection
    {
        return AwarenessEnrollment::all()->filter(function($enrollment) use ($awarenessId) {
            return isset($enrollment->course_data['id']) && $enrollment->course_data['id'] == $awarenessId;
        });
    }

    public static function findTopicIndex(array $topicsData, string $topicId): ?int
    {
        foreach ($topicsData as $index => $topicData) {
            if ($topicData['id'] == $topicId) return $index;
        }
        return null;
    }

    public static function findLessonIndex(array $lessonsData, string $topicId, string $lessonId): ?int
    {
        foreach ($lessonsData as $index => $lessonData) {
            if ($lessonData['lesson_id'] == $lessonId && $lessonData['topic_id'] == $topicId) {
                return $index;
            }
        }
        return null;
    }

    public static function findQuestionIndex(array $questions, string $questionId): ?int
    {
        foreach ($questions as $index => $question) {
            if ($question['id'] == $questionId) return $index;
        }
        return null;
    }

    public static function recalculateCourseTotals(Awareness $awareness): array
    {
        $topics = $awareness->topics()->with('lessons')->get();
        $totalTopics = $topics->count();
        $totalLessons = 0;
        foreach ($topics as $topic) {
            $totalLessons += $topic->lessons()->count();
        }
        return ['total_topics' => $totalTopics, 'total_lessons' => $totalLessons];
    }

    public static function recalculateCompletionPercentage(int $completedLessons, int $totalLessons): float
    {
        if ($totalLessons == 0) return 0;
        $validCompletedLessons = min($completedLessons, $totalLessons);
        $percentage = round(($validCompletedLessons / $totalLessons) * 100, 2);
        return min($percentage, 100);
    }

    public static function countCompletedLessons(array $lessonsData): int
    {
        return collect($lessonsData)->where('completed', true)->count();
    }

    public static function countTopicCompletedLessons(array $lessonsData, string $topicId): int
    {
        return collect($lessonsData)->where('topic_id', $topicId)->where('completed', true)->count();
    }

    public static function updateLessonReadableStatus(array &$lessonsData): void
    {
        $foundFirstIncomplete = false;
        foreach ($lessonsData as &$lessonData) {
            if ($lessonData['completed']) {
                $lessonData['readable'] = true;
            } elseif (!$foundFirstIncomplete) {
                $lessonData['readable'] = true;
                $foundFirstIncomplete = true;
            } else {
                $lessonData['readable'] = false;
            }
        }
    }

    public static function findLessonInsertPosition(array $lessonsData, string $topicId, int $lessonOrder, Awareness $awareness): int
    {
        $topics = $awareness->topics()->orderBy('order')->get();
        $targetTopicOrder = null;
        foreach ($topics as $topic) {
            if ((string)$topic->_id === $topicId) {
                $targetTopicOrder = $topic->order;
                break;
            }
        }
        if ($targetTopicOrder === null) return count($lessonsData);
        for ($i = 0; $i < count($lessonsData); $i++) {
            $currentLessonTopicId = $lessonsData[$i]['topic_id'];
            $currentTopicOrder = null;
            foreach ($topics as $topic) {
                if ((string)$topic->_id === $currentLessonTopicId) {
                    $currentTopicOrder = $topic->order;
                    break;
                }
            }
            if ($currentTopicOrder > $targetTopicOrder) {
                return $i;
            }
            if ($currentTopicOrder === $targetTopicOrder) {
                $currentLesson = $awareness->topics()->find($currentLessonTopicId)->lessons()->find($lessonsData[$i]['lesson_id']);
                if ($currentLesson && $currentLesson->order > $lessonOrder) {
                    return $i;
                }
            }
        }
        return count($lessonsData);
    }

    public static function buildQuestionsArray(AwarenessTopicLesson $lesson): array
    {
        if ($lesson->lesson_type === 'content') return [];
        $questions = [];
        foreach ($lesson->questions as $question) {
            $questions[] = ['id' => (string)$question->_id, 'user_answer' => '', 'correct' => false];
        }
        return $questions;
    }
    
    public static function calculateCertificateEligibility(Awareness $awareness, array $courseData, array $lessonsData): bool
    {
        if ($awareness->issue_certificate !== '1') return false;
        if ((int)$courseData['completion_percentage'] !== 100) return false;

        foreach ($lessonsData as $lessonData) {
            if (isset($lessonData['lesson_type']) && $lessonData['lesson_type'] === 'final_exam') {
                $examScore = $lessonData['score'] ?? 0;
                return $examScore >= 80;
            }
        }
        return true;
    }

    public static function saveEnrollment(AwarenessEnrollment $enrollment, array $courseData, array $topicsData, array $lessonsData): bool
    {
        try {
            $enrollment->course_data = $courseData;
            $enrollment->topics_data = $topicsData;
            $enrollment->lessons_data = $lessonsData;
            $enrollment->save();
            return true;
        } catch (\Exception $e) {
            Log::error('Error saving enrollment: ' . $e->getMessage());
            return false;
        }
    }

    public static function updateCourseInfo(string $awarenessId, array $updatedFields): bool
    {
        try {
            $enrollments = self::findCourseEnrollments($awarenessId);
            $awareness = Awareness::find($awarenessId);
            if (!$awareness) {
                Log::error("Awareness course not found: {$awarenessId}");
                return false;
            }
            foreach ($enrollments as $enrollment) {
                $courseData = $enrollment->course_data;
                $lessonsData = $enrollment->lessons_data;
                if (isset($updatedFields['issue_certificate'])) {
                    $courseData['certificate_eligibility'] = self::calculateCertificateEligibility($awareness, $courseData, $lessonsData);
                }
                self::saveEnrollment($enrollment, $courseData, $enrollment->topics_data, $lessonsData);
            }
            Log::info("Updated course info for {$enrollments->count()} enrollments");
            return true;
        } catch (\Exception $e) {
            Log::error('Error updating course info in enrollments: ' . $e->getMessage());
            return false;
        }
    }

    public static function deleteCourseEnrollments(string $awarenessId): bool
    {
        try {
            $enrollments = self::findCourseEnrollments($awarenessId);
            $count = $enrollments->count();
            foreach ($enrollments as $enrollment) {
                $enrollment->delete();
            }
            Log::info("Deleted {$count} enrollments for course: {$awarenessId}");
            return true;
        } catch (\Exception $e) {
            Log::error('Error deleting course enrollments: ' . $e->getMessage());
            return false;
        }
    }

    public static function addTopicToEnrollments(string $awarenessId, AwarenessTopic $topic): bool
    {
        try {
            $enrollments = self::findCourseEnrollments($awarenessId);
            foreach ($enrollments as $enrollment) {
                $courseData = $enrollment->course_data;
                $topicsData = $enrollment->topics_data;
                $topicsData[] = ['id' => (string)$topic->_id, 'total_lessons' => 0, 'completed_lessons' => 0];
                $courseData['total_topics'] = count($topicsData);
                self::saveEnrollment($enrollment, $courseData, $topicsData, $enrollment->lessons_data);
            }
            Log::info("Added topic {$topic->_id} to {$enrollments->count()} enrollments");
            return true;
        } catch (\Exception $e) {
            Log::error('Error adding topic to enrollments: ' . $e->getMessage());
            return false;
        }
    }

    public static function updateTopicInEnrollments(string $awarenessId, string $topicId): bool
    {
        try {
            $enrollments = self::findCourseEnrollments($awarenessId);
            foreach ($enrollments as $enrollment) {
                $topicsData = $enrollment->topics_data;
                $topicIndex = self::findTopicIndex($topicsData, $topicId);
                if ($topicIndex !== null) {
                    self::saveEnrollment($enrollment, $enrollment->course_data, $topicsData, $enrollment->lessons_data);
                }
            }
            Log::info("Updated topic {$topicId} in {$enrollments->count()} enrollments");
            return true;
        } catch (\Exception $e) {
            Log::error('Error updating topic in enrollments: ' . $e->getMessage());
            return false;
        }
    }

    public static function deleteTopicFromEnrollments(string $awarenessId, string $topicId): bool
    {
        try {
            $enrollments = self::findCourseEnrollments($awarenessId);
            $awareness = Awareness::find($awarenessId);
            foreach ($enrollments as $enrollment) {
                $courseData = $enrollment->course_data;
                $topicsData = $enrollment->topics_data;
                $lessonsData = $enrollment->lessons_data;
                $topicIndex = self::findTopicIndex($topicsData, $topicId);
                if ($topicIndex !== null) {
                    unset($topicsData[$topicIndex]);
                    $topicsData = array_values($topicsData);
                }
                $deletedTopicCompletedLessons = self::countTopicCompletedLessons($lessonsData, $topicId);
                $hadReadableLesson = collect($lessonsData)->where('topic_id', $topicId)->where('readable', true)->isNotEmpty();
                $lessonsData = array_filter($lessonsData, fn($lesson) => $lesson['topic_id'] !== $topicId);
                $lessonsData = array_values($lessonsData);
                if ($hadReadableLesson && count($lessonsData) > 0) {
                    self::updateLessonReadableStatus($lessonsData);
                }
                $totals = self::recalculateCourseTotals($awareness);
                $courseData['total_topics'] = $totals['total_topics'];
                $courseData['total_lessons'] = $totals['total_lessons'];
                $courseData['completed_lessons'] = max(0, $courseData['completed_lessons'] - $deletedTopicCompletedLessons);
                $completedLessons = self::countCompletedLessons($lessonsData);
                $courseData['completion_percentage'] = self::recalculateCompletionPercentage($completedLessons, $courseData['total_lessons']);
                $courseData['certificate_eligibility'] = self::calculateCertificateEligibility($awareness, $courseData, $lessonsData);
                self::saveEnrollment($enrollment, $courseData, $topicsData, $lessonsData);
            }
            Log::info("Deleted topic {$topicId} from {$enrollments->count()} enrollments");
            return true;
        } catch (\Exception $e) {
            Log::error('Error deleting topic from enrollments: ' . $e->getMessage());
            return false;
        }
    }

    public static function addLessonToEnrollments(string $awarenessId, string $topicId, AwarenessTopicLesson $lesson): bool
    {
        try {
            $enrollments = self::findCourseEnrollments($awarenessId);
            $awareness = Awareness::find($awarenessId);
            foreach ($enrollments as $enrollment) {
                $courseData = $enrollment->course_data;
                $topicsData = $enrollment->topics_data;
                $lessonsData = $enrollment->lessons_data;
                $newLessonData = [
                    'lesson_id' => (string)$lesson->_id,
                    'topic_id' => $topicId,
                    'readable' => false,
                    'completed' => false,
                    'completed_at' => null,
                    'score' => $lesson->lesson_type === 'content' ? null : 0
                ];
                if ($lesson->lesson_type !== 'content') {
                    $newLessonData['questions'] = self::buildQuestionsArray($lesson);
                }
                $insertPosition = self::findLessonInsertPosition($lessonsData, $topicId, $lesson->order, $awareness);
                array_splice($lessonsData, $insertPosition, 0, [$newLessonData]);
                self::updateLessonReadableStatus($lessonsData);
                $topicIndex = self::findTopicIndex($topicsData, $topicId);
                if ($topicIndex !== null) {
                    $topicsData[$topicIndex]['total_lessons']++;
                }
                $courseData['total_lessons']++;
                $completedLessons = self::countCompletedLessons($lessonsData);
                $courseData['completion_percentage'] = self::recalculateCompletionPercentage($completedLessons, $courseData['total_lessons']);
                self::saveEnrollment($enrollment, $courseData, $topicsData, $lessonsData);
            }
            Log::info("Added lesson {$lesson->_id} to {$enrollments->count()} enrollments");
            return true;
        } catch (\Exception $e) {
            Log::error('Error adding lesson to enrollments: ' . $e->getMessage());
            return false;
        }
    }

    public static function updateLessonInEnrollments(string $awarenessId, string $topicId, string $lessonId, AwarenessTopicLesson $lesson): bool
    {
        try {
            $enrollments = self::findCourseEnrollments($awarenessId);
            foreach ($enrollments as $enrollment) {
                $lessonsData = $enrollment->lessons_data;
                $lessonIndex = self::findLessonIndex($lessonsData, $topicId, $lessonId);
                if ($lessonIndex !== null) {
                    if ($lesson->lesson_type === 'content') {
                        unset($lessonsData[$lessonIndex]['questions']);
                        $lessonsData[$lessonIndex]['score'] = null;
                    } else {
                        $lessonsData[$lessonIndex]['questions'] = self::buildQuestionsArray($lesson);
                        if (!isset($lessonsData[$lessonIndex]['score'])) {
                            $lessonsData[$lessonIndex]['score'] = 0;
                        }
                    }
                    self::saveEnrollment($enrollment, $enrollment->course_data, $enrollment->topics_data, $lessonsData);
                }
            }
            Log::info("Updated lesson {$lessonId} in {$enrollments->count()} enrollments");
            return true;
        } catch (\Exception $e) {
            Log::error('Error updating lesson in enrollments: ' . $e->getMessage());
            return false;
        }
    }

    public static function deleteLessonFromEnrollments(string $awarenessId, string $topicId, string $lessonId): bool
    {
        try {
            $enrollments = self::findCourseEnrollments($awarenessId);
            $awareness = Awareness::find($awarenessId);
            foreach ($enrollments as $enrollment) {
                $courseData = $enrollment->course_data;
                $topicsData = $enrollment->topics_data;
                $lessonsData = $enrollment->lessons_data;
                $lessonIndex = self::findLessonIndex($lessonsData, $topicId, $lessonId);
                if ($lessonIndex !== null) {
                    $wasCompleted = $lessonsData[$lessonIndex]['completed'] ?? false;
                    $wasReadable = $lessonsData[$lessonIndex]['readable'] ?? false;
                    unset($lessonsData[$lessonIndex]);
                    $lessonsData = array_values($lessonsData);
                    if ($wasReadable && count($lessonsData) > 0) {
                        self::updateLessonReadableStatus($lessonsData);
                    }
                    $topicIndex = self::findTopicIndex($topicsData, $topicId);
                    if ($topicIndex !== null) {
                        $topicsData[$topicIndex]['total_lessons'] = max(0, $topicsData[$topicIndex]['total_lessons'] - 1);
                        if ($wasCompleted) {
                            $topicsData[$topicIndex]['completed_lessons'] = max(0, $topicsData[$topicIndex]['completed_lessons'] - 1);
                        }
                    }
                    $courseData['total_lessons'] = max(0, $courseData['total_lessons'] - 1);
                    if ($wasCompleted) {
                        $courseData['completed_lessons'] = max(0, $courseData['completed_lessons'] - 1);
                    }
                    $completedLessons = self::countCompletedLessons($lessonsData);
                    $courseData['completion_percentage'] = self::recalculateCompletionPercentage($completedLessons, $courseData['total_lessons']);
                    $courseData['certificate_eligibility'] = self::calculateCertificateEligibility($awareness, $courseData, $lessonsData);
                    self::saveEnrollment($enrollment, $courseData, $topicsData, $lessonsData);
                }
            }
            Log::info("Deleted lesson {$lessonId} from {$enrollments->count()} enrollments");
            return true;
        } catch (\Exception $e) {
            Log::error('Error deleting lesson from enrollments: ' . $e->getMessage());
            return false;
        }
    }

    public static function updateQuestionInEnrollments(string $awarenessId, string $topicId, string $lessonId, AwarenessTopicLessonQuestion $question): bool
    {
        try {
            $enrollments = self::findCourseEnrollments($awarenessId);
            foreach ($enrollments as $enrollment) {
                $lessonsData = $enrollment->lessons_data;
                $lessonIndex = self::findLessonIndex($lessonsData, $topicId, $lessonId);
                if ($lessonIndex !== null && isset($lessonsData[$lessonIndex]['questions'])) {
                    $questions = $lessonsData[$lessonIndex]['questions'];
                    $questionIndex = self::findQuestionIndex($questions, (string)$question->_id);
                    if ($questionIndex !== null) {
                        $lessonsData[$lessonIndex]['questions'][$questionIndex]['id'] = (string)$question->_id;
                    } else {
                        $lessonsData[$lessonIndex]['questions'][] = ['id' => (string)$question->_id, 'user_answer' => '', 'correct' => false];
                    }
                    self::saveEnrollment($enrollment, $enrollment->course_data, $enrollment->topics_data, $lessonsData);
                }
            }
            Log::info("Updated question {$question->_id} in {$enrollments->count()} enrollments");
            return true;
        } catch (\Exception $e) {
            Log::error('Error updating question in enrollments: ' . $e->getMessage());
            return false;
        }
    }

    public static function deleteQuestionFromEnrollments(string $awarenessId, string $topicId, string $lessonId, string $questionId): bool
    {
        try {
            $enrollments = self::findCourseEnrollments($awarenessId);
            foreach ($enrollments as $enrollment) {
                $lessonsData = $enrollment->lessons_data;
                $lessonIndex = self::findLessonIndex($lessonsData, $topicId, $lessonId);
                if ($lessonIndex !== null && isset($lessonsData[$lessonIndex]['questions'])) {
                    $questions = $lessonsData[$lessonIndex]['questions'];
                    $questionIndex = self::findQuestionIndex($questions, $questionId);
                    if ($questionIndex !== null) {
                        unset($lessonsData[$lessonIndex]['questions'][$questionIndex]);
                        $lessonsData[$lessonIndex]['questions'] = array_values($lessonsData[$lessonIndex]['questions']);
                        self::saveEnrollment($enrollment, $enrollment->course_data, $enrollment->topics_data, $lessonsData);
                    }
                }
            }
            Log::info("Deleted question {$questionId} from {$enrollments->count()} enrollments");
            return true;
        } catch (\Exception $e) {
            Log::error('Error deleting question from enrollments: ' . $e->getMessage());
            return false;
        }
    }

    public static function fixCorruptedEnrollments(): array
    {
        try {
            $allEnrollments = AwarenessEnrollment::all();
            $fixedCount = 0;
            $details = [];

            foreach ($allEnrollments as $enrollment) {
                $courseData = $enrollment->course_data;
                $topicsData = $enrollment->topics_data;
                $lessonsData = $enrollment->lessons_data;
                $wasCorrupted = false;

                $actualCompletedLessons = self::countCompletedLessons($lessonsData);
                if ($courseData['completed_lessons'] != $actualCompletedLessons) {
                    $courseData['completed_lessons'] = $actualCompletedLessons;
                    $wasCorrupted = true;
                    $details[] = "Course {$courseData['id']}: Fixed completed_lessons from {$enrollment->course_data['completed_lessons']} to {$actualCompletedLessons}";
                }

                $correctPercentage = self::recalculateCompletionPercentage($actualCompletedLessons, $courseData['total_lessons']);
                if (abs($courseData['completion_percentage'] - $correctPercentage) > 0.01) {
                    $courseData['completion_percentage'] = $correctPercentage;
                    $wasCorrupted = true;
                    $details[] = "Course {$courseData['id']}: Fixed completion_percentage from {$enrollment->course_data['completion_percentage']}% to {$correctPercentage}%";
                }

                foreach ($topicsData as $index => $topicData) {
                    $actualTopicCompleted = self::countTopicCompletedLessons($lessonsData, $topicData['id']);
                    if ($topicData['completed_lessons'] != $actualTopicCompleted) {
                        $topicsData[$index]['completed_lessons'] = $actualTopicCompleted;
                        $wasCorrupted = true;
                        $details[] = "Topic {$topicData['id']}: Fixed completed_lessons from {$topicData['completed_lessons']} to {$actualTopicCompleted}";
                    }
                }

                $courseId = $courseData['id'] ?? null;
                if ($courseId) {
                    $awareness = Awareness::find($courseId);
                    if ($awareness) {
                        $currentEligibility = $courseData['certificate_eligibility'] ?? false;
                        $correctEligibility = self::calculateCertificateEligibility($awareness, $courseData, $lessonsData);

                        if ($currentEligibility !== $correctEligibility) {
                            $courseData['certificate_eligibility'] = $correctEligibility;
                            $wasCorrupted = true;
                            $eligibilityText = $correctEligibility ? 'eligible' : 'not eligible';
                            $details[] = "Course {$courseData['id']}: Fixed certificate_eligibility to {$eligibilityText}";
                        }
                    }
                }

                if ($wasCorrupted) {
                    self::saveEnrollment($enrollment, $courseData, $topicsData, $lessonsData);
                    $fixedCount++;
                }
            }

            $summary = $fixedCount > 0
                ? "Issues found and fixed: " . implode('; ', array_slice($details, 0, 5)) . ($fixedCount > 5 ? "... and " . ($fixedCount - 5) . " more." : "")
                : "No corrupted data found.";

            Log::info("Fixed {$fixedCount} corrupted enrollments");
            return ['fixed_count' => $fixedCount,'details' => $summary];
        } catch (\Exception $e) {
            Log::error('Error fixing corrupted enrollments: ' . $e->getMessage());
            throw $e;
        }
    }

    public static function getEnrollmentTrackerData(): array
    {
        try {
            $enrollments = AwarenessEnrollment::all();
            $enrollmentData = [];

            foreach ($enrollments as $enrollment) {
                $courseId = $enrollment->course_data['id'] ?? null;
                $course = null;
                if ($courseId) $course = Awareness::find($courseId);

                $user = User::find($enrollment->user_id);

                $enrollmentData[] = [
                    '_id' => $enrollment->_id,
                    'user_id' => $enrollment->user_id,
                    'user_name' => $user ? $user->name : 'N/A',
                    'user_email' => $user ? $user->email : 'N/A',
                    'course_name' => $course ? $course->title : 'N/A',
                    'course_data' => [
                        'id' => $enrollment->course_data['id'] ?? 'N/A',
                        'completion_percentage' => $enrollment->course_data['completion_percentage'] ?? 0,
                        'total_lessons' => $enrollment->course_data['total_lessons'] ?? 0,
                        'completed_lessons' => $enrollment->course_data['completed_lessons'] ?? 0,
                        'certificate_eligibility' => $enrollment->course_data['certificate_eligibility'] ?? false,
                        'certificate_locked' => $enrollment->course_data['certificate_locked'] ?? false,
                    ],
                    'created_at' => $enrollment->created_at,
                ];
            }

            usort($enrollmentData, function($a, $b) {
                return strtotime($b['created_at']) - strtotime($a['created_at']);
            });

            return $enrollmentData;
        } catch (\Exception $e) {
            Log::error('Error getting enrollment tracker data: ' . $e->getMessage());
            throw $e;
        }
    }
}
