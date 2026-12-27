<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Two sample entries for each Information, Admission and Facilities page, so the school sees how a page looks before
 * writing its own. Each one says it is a sample and claims nothing (no numbers, approvals or results). A page that
 * already has an entry is left alone. The office edits or deletes them like any other entry.
 */
return new class extends Migration
{
    /** kind => [[title, text], [title, text]] */
    private const DOCUMENTS = [
        'teaching-permission' => [['Teaching permission letter', 'The school\'s teaching permission letter will be published here.'], ['Recognition letter', 'The school\'s recognition letter will be published here.']],
        'nationalization' => [['Information about nationalization', 'Information about the nationalization of the school will be published here.'], ['Related orders', 'Orders and letters about nationalization will be added here.']],
        'statistics-report' => [['Student statistics', 'The yearly student statistics of the school will be published here.'], ['Result statistics', 'The yearly result statistics of the school will be published here.']],
        'govt-approval' => [['Government approval letter', 'The government approval letter of the school will be published here.'], ['Board approval', 'Approval letters from the education board will be published here.']],
        'mpo-information' => [['MPO status', 'Information about the MPO status of the school will be published here.'], ['MPO related letters', 'Letters about MPO will be added here.']],
        'citizen-charter' => [['Our services', 'The services the school office gives, and how long each one takes, will be listed here.'], ['Complaints and suggestions', 'Guardians and students can bring complaints and suggestions to the school office. The procedure will be written here.']],
        'how-to-apply' => [['Steps to apply', "1. Collect the admission form from the office or apply online.\n2. Fill in the form with correct information.\n3. Submit it to the school office before the last date."], ['Documents needed', "Birth registration certificate of the student\nPhotographs of the student\nNational ID of the guardian"]],
        'admission-test' => [['About the admission test', 'The subjects, date and time of the admission test will be announced here.'], ['On the test day', 'Come early and bring the admit card and a pen.']],
        'admission-policy' => [['Who can apply', 'The age and class requirements for admission will be written here.'], ['Selection', 'How students are selected for admission will be written here.']],
        'registration-system' => [['How registration works', 'After admission, students are registered through the school office.'], ['Keeping information correct', 'Check the spelling of names and the date of birth against the birth registration certificate.']],
        'admission-notice' => [['Admission notice', 'The admission notice for the coming session will be published here.'], ['Last date to apply', 'The last date to apply will be announced by the school office.']],
        'admission-result' => [['Admission result', 'The list of selected students will be published here after the admission test.'], ['After the result', 'Selected students should complete admission at the school office within the announced time.']],
    ];

    private const FACILITIES = [
        'playground' => [['School playground', 'Space for football, cricket and the yearly sports day.'], ['Games and sports', 'Students take part in indoor and outdoor games under the guidance of teachers.']],
        'physics-lab' => [['Physics laboratory', 'Where students do their practical classes of physics.'], ['Practical classes', 'The routine and rules of the physics practical classes will be written here.']],
        'chemistry-lab' => [['Chemistry laboratory', 'Where students do their practical classes of chemistry.'], ['Safety rules', 'Follow the teacher\'s instructions, wear an apron and do not taste or smell chemicals.']],
        'biology-lab' => [['Biology laboratory', 'Where students do their practical classes of biology.'], ['Specimens and charts', 'Models, charts and specimens help students learn by seeing.']],
        'ict-lab' => [['Computer lab', 'Where students learn to use computers.'], ['ICT classes', 'The routine and rules of the computer lab will be written here.']],
        'extra-activities' => [['Cultural activities', 'Recitation, music, drawing and debate through the year.'], ['Clubs', 'Science, language and sports clubs for students.']],
        'auditorium' => [['School auditorium', 'Used for assemblies, cultural programmes and meetings.'], ['Events', 'Programmes held in the auditorium will be shown here.']],
        'transport' => [['School transport', 'Information about transport for students will be written here.'], ['Routes and timing', 'The routes and pick-up times will be listed here.']],
        'hostel' => [['Student hostel', 'Information about the hostel will be written here.'], ['Hostel rules', 'The rules, seat allotment and fees of the hostel will be written here.']],
    ];

    public function up(): void
    {
        // tests count the entries of these pages: they make their own
        if (app()->environment('testing')) {
            return;
        }

        foreach (['website_documents' => self::DOCUMENTS, 'facility_items' => self::FACILITIES] as $table => $pages) {
            foreach ($pages as $kind => $entries) {
                if (DB::table($table)->where('kind', $kind)->exists()) {
                    continue;
                }

                DB::table($table)->insert(array_map(fn (array $entry) => [
                    'kind' => $kind, 'title' => 'Sample: ' . $entry[0], 'body' => $entry[1], 'published' => true, 'created_at' => now(), 'updated_at' => now(),
                ], $entries));
            }
        }
    }

    /** the office may have rewritten them by now: nothing is removed */
    public function down(): void
    {
    }
};
