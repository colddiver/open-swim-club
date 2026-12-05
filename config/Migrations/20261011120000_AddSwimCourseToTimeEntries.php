<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The course a practice time was swum in.
 *
 * A meet result takes its course from the meet, and that is where every query reads it. A practice
 * has no course of its own: a 25 m pool can only be short course, but a 50 m pool is set up either
 * way, and a 100 free short course and long course are different events. The stopwatch asked which
 * and threw the answer away, so a practice time could never be compared with the swimmer's best for
 * the same event.
 *
 * Null for meet results, which keep reading the meet's course; set for practice times. Practice
 * times also stop claiming to count for club records — they never did, since the records board
 * reads meets only, but the column defaulted to true and said otherwise.
 */
class AddSwimCourseToTimeEntries extends BaseMigration
{
    public function up(): void
    {
        $this->table('swim_time_entries')
            ->addColumn('swim_course_id', 'integer', [
                'default' => null,
                'null'    => true,
                'signed'  => false,
                'after'   => 'swim_event_id',
                'comment' => 'Practice times only; a meet result takes its course from the meet',
            ])
            ->addIndex(['swim_course_id'], ['name' => 'swim_time_entries_swim_course_id'])
            ->addForeignKey('swim_course_id', 'swim_courses', 'id', [
                'delete'     => 'SET_NULL',
                'update'     => 'NO_ACTION',
                'constraint' => 'fk_swim_time_entries_course',
            ])
            ->update();

        $this->execute('UPDATE swim_time_entries SET counts_for_club_records = 0 WHERE practice_id IS NOT NULL');
    }

    public function down(): void
    {
        $this->table('swim_time_entries')
            ->dropForeignKey('swim_course_id')
            ->removeIndexByName('swim_time_entries_swim_course_id')
            ->removeColumn('swim_course_id')
            ->update();
    }
}
