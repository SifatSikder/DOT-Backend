<?php

namespace App\Services\Awareness;

use App\Models\AwarenessEnrollment;
use App\Models\UserCourseLock;
use Illuminate\Support\Facades\Auth;

class AwarenessDataTransformer
{
    public static function transformCourseData($course, int $userPackageLevel, ?AwarenessEnrollment $enrollment = null): array
    {
        $user = Auth::user();
        $userCourseLock = UserCourseLock::where('user_id', $user->_id)->where('course_id', $course->_id)->first();

        if ($userCourseLock && !$userCourseLock->course_lock) {
            $accessibility = true;
        } else {
            $packageAccessible = $course->package && $course->package->package_level <= $userPackageLevel;
            if ($packageAccessible) {
                $accessibility = true;
            } else {
                $lockType = $course->lock_type ?? 'none';
                $accessibility = $lockType !== 'course';
            }
        }

        $courseData = [
            '_id' => $course->_id,
            'title' => $course->title,
            'description' => $course->description ?? '',
            'banner_full_path' => $course->banner_full_path,
            'created_at' => $course->created_at,
            'accessibility' => $accessibility,
            'completion_percentage' => AwarenessUserService::findCompletionPercentage($course->_id),
            'package' => $course->package ? $course->package->toArray() : null,
            'course_cost' => $course->course_cost ?? 0,
            'currency' => $course->currency ?? 'USD',
            'course_cost_bkash' => $course->course_cost_bkash ?? 0,
            'currency_bkash' => $course->currency_bkash ?? 'BDT',
            'lock_type' => $course->lock_type ?? 'none'
        ];
        if ($enrollment) {
            $courseData['enrollment_details'] = [
                'course_data' => $enrollment->course_data,
                'topics_data' => $enrollment->topics_data,
                'lessons_data' => $enrollment->lessons_data,
                'enrolled_at' => $enrollment->created_at,
            ];
        }
        return $courseData;
    }

    public static function buildQuestionsData($lesson): array
    {
        $questions = [];
        foreach ($lesson->questions as $question) {
            $questions[] = [ 'id' => $question->_id, 'user_answer' => '','correct' => false];
        }
        return $questions;
    }

    public static function buildLessonData($lesson, string $topicId, bool $isFirstLesson): array
    {
        $lessonData = [
            'lesson_id' => $lesson->_id,
            'topic_id' => $topicId,
            'readable' => $isFirstLesson,
            'completed' => false,
            'completed_at' => null,
            'score' => $lesson->lesson_type === 'content' ? null : 0
        ];
        if ($lesson->lesson_type !== 'content') $lessonData['questions'] = self::buildQuestionsData($lesson);
        return $lessonData;
    }

    public static function processTopicsAndLessons($awareness): array
    {
        $topics = $awareness->topics;
        $topicsData = [];
        $lessonsData = [];
        $courseTotalLessons = 0;
        $isFirstLesson = true;
        foreach ($topics as $topic) {
            $lessons = $topic->lessons;
            $totalLessons = count($lessons);
            $courseTotalLessons += $totalLessons;

            $topicsData[] = ['id' => $topic->_id, 'total_lessons' => $totalLessons, 'completed_lessons' => 0];

            foreach ($lessons as $lesson) {
                $lessonsData[] = self::buildLessonData($lesson, $topic->_id, $isFirstLesson);
                $isFirstLesson = false;
            }
        }
        return [
            'topicsData' => $topicsData, 
            'lessonsData' => $lessonsData, 
            'courseTotalLessons' => $courseTotalLessons, 
            'totalTopics' => count($topics)
        ];
    }
}