<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\lms;

/**
 * The only builder of a lesson's content for a page. Text, video and files come out only when
 * Access said the lesson is readable; a quiz's questions and answers never do.
 */
final class LessonView
{
    public const VIDEO = 'video';

    public const READ = 'read';

    /** What a row's type icon shows: quiz, video (a lesson with a video) or read. */
    public static function kind(Lesson $lesson): string
    {
        if ($lesson->type === Lesson::QUIZ) {
            return Lesson::QUIZ;
        }

        return $lesson->video !== null && Video::valid($lesson->video) ? self::VIDEO : self::READ;
    }

    /**
     * @return array{state:string,title:string,opensAt:?int}|array{state:string,type:string,title:string,body:string,video:?array{provider:string,id:string,embed:string,hash?:string},seconds:int,files:list<array{id:int,name:string,size:int,url:string}>}
     */
    public static function of(Decision $decision): array
    {
        $lesson = $decision->lesson;
        if ($lesson === null || !$decision->readable()) {
            return array('state' => $decision->state, 'title' => $lesson?->title ?? '', 'opensAt' => $decision->opensAt);
        }
        if ($lesson->type === Lesson::QUIZ) {
            return array('state' => $decision->state, 'type' => Lesson::QUIZ, 'title' => $lesson->title, 'body' => '', 'video' => null, 'seconds' => 0, 'files' => array());
        }
        $video = $lesson->video === null || !Video::valid($lesson->video) ? null : array(
            'provider' => $lesson->video['provider'],
            'id'       => $lesson->video['id'],
            'embed'    => Video::embedUrl($lesson->video),
        ) + array_intersect_key($lesson->video, array('hash' => true));

        return array(
            'state'   => $decision->state,
            'type'    => Lesson::LESSON,
            'title'   => $lesson->title,
            'body'    => $lesson->body,
            'video'   => $video,
            'seconds' => $lesson->seconds,
            'files'   => Files::ofLesson($lesson, $decision),
        );
    }
}
