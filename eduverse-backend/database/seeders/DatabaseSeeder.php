<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Courses\Models\Category;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Parents\Models\ParentChildLink;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Video\Services\YouTubeService;
use Illuminate\Database\Seeder;

/**
 * Namuna ma'lumotlar. YouTube videolari haqiqiy, ochiq o'zbek tilidagi darslar bo'lib,
 * 2026-11-25 da YouTube oEmbed orqali mavjudligi tekshirilgan. Mualliflik huquqi
 * video egalariga tegishli; platforma ularni faqat YouTube pleyeri orqali ko'rsatadi.
 */
class DatabaseSeeder extends Seeder
{
    public function run(YouTubeService $youtube): void
    {
        $admin = $this->user('+998900000001', 'admin@eduverse.uz', 'Platforma administratori', platformAdmin: true);
        $centerAdmin = $this->user('+998900000002', 'dilnoza@bilim.uz', 'Dilnoza Rahimova');
        $teacher = $this->user('+998900000003', 'aziz@bilim.uz', 'Aziz Karimov');
        $student = $this->user('+998900000004', 'jasur@eduverse.uz', 'Jasur Toshmatov');
        $parent = $this->user('+998900000005', 'nodira@eduverse.uz', 'Nodira Toshmatova');
        $indieTeacher = $this->user('+998900000006', 'sardor@eduverse.uz', 'Sardor Aliyev');

        $categories = collect([
            ['name' => 'Matematika', 'slug' => 'matematika', 'icon' => 'calculator'],
            ['name' => 'Ingliz tili', 'slug' => 'ingliz-tili', 'icon' => 'languages'],
            ['name' => 'Dasturlash', 'slug' => 'dasturlash', 'icon' => 'code'],
            ['name' => 'Fizika', 'slug' => 'fizika', 'icon' => 'atom'],
            ['name' => 'Ona tili', 'slug' => 'ona-tili', 'icon' => 'book-open'],
        ])->mapWithKeys(fn ($c, $i) => [
            $c['slug'] => Category::updateOrCreate(['slug' => $c['slug']], $c + ['position' => $i]),
        ]);

        $center = Tenant::updateOrCreate(['slug' => 'bilim-markazi'], [
            'name' => 'Bilim o\'quv markazi',
            'type' => 'center',
            'status' => Tenant::STATUS_ACTIVE,
            'city' => 'Toshkent',
            'phone' => '+998712000000',
            'description' => 'Maktab o\'quvchilari va abituriyentlar uchun matematika, ingliz tili va dasturlash kurslari.',
            'owner_user_id' => $centerAdmin->id,
        ]);
        $this->role($center, $centerAdmin, User::ROLE_CENTER_ADMIN);
        $this->role($center, $teacher, User::ROLE_TEACHER);
        $this->role($center, $student, User::ROLE_STUDENT);

        $indie = Tenant::updateOrCreate(['slug' => 'sardor-aliyev'], [
            'name' => 'Sardor Aliyev — dasturlash',
            'type' => 'independent',
            'status' => Tenant::STATUS_ACTIVE,
            'city' => 'Samarqand',
            'description' => 'Mustaqil o\'qituvchi: Python dasturlash bo\'yicha amaliy darslar.',
            'owner_user_id' => $indieTeacher->id,
        ]);
        $this->role($indie, $indieTeacher, User::ROLE_CENTER_ADMIN);
        $this->role($indie, $indieTeacher, User::ROLE_TEACHER);

        $math = $this->course($youtube, $center, $teacher, $categories['matematika'], [
            'title' => 'Boshlang\'ich sinf matematikasi',
            'slug' => 'boshlangich-matematika',
            'summary' => '1–3-sinf o\'quvchilari uchun matematika asoslari: sonlar, qo\'shish va ayirish.',
            'description' => "Kurs boshlang'ich sinf matematika darslarini bir joyga jamlaydi.\n\nHar bir dars YouTube'dagi ochiq video dars asosida tuzilgan. Darsni ko'rib bo'lgach «Darsni tugatdim» tugmasini bosing — natijangiz saqlanadi va ota-onangiz ham ko'ra oladi.",
            'price' => 0,
            'level' => 'beginner',
        ], [
            '1-sinf' => [
                ['1-sinf matematika: 1-dars', 'bzJQ6qOP_Ic', true],
            ],
            '3-sinf' => [
                ['3-sinf matematika: 1-dars', 'H76-STMEUYE', false],
            ],
            'Imtihonga tayyorlov' => [
                ['Matematikadan boshlang\'ich darslar: 1-dars', 'ObX3gHAZ-5c', false],
            ],
        ]);

        $english = $this->course($youtube, $center, $teacher, $categories['ingliz-tili'], [
            'title' => 'Ingliz tili noldan',
            'slug' => 'ingliz-tili-noldan',
            'summary' => 'Ingliz tilini endi boshlayotganlar uchun: birinchi so\'zlar, raqamlar va multfilm orqali o\'rganish.',
            'description' => "Ingliz tilini noldan o'rganmoqchi bo'lganlar uchun kurs.\n\nDarslar YouTube'dagi o'zbek tilidagi ochiq video darslardan tanlab olingan.",
            'price' => 0,
            'level' => 'beginner',
        ], [
            'Kirish' => [
                ['Ingliz tilini o\'rganishni boshlash: 1-dars', '2Bhyi01uK1k', true],
                ['Ingliz tilida raqamlar', 'MThgBfjNqJk', false],
            ],
            'Multfilm orqali' => [
                ['«Ralf internetni buzyapti» multfilmi orqali ingliz tili', 'fEoWy3a9tG4', false],
            ],
        ]);

        $python = $this->course($youtube, $indie, $indieTeacher, $categories['dasturlash'], [
            'title' => 'Python dasturlash asoslari',
            'slug' => 'python-asoslari',
            'summary' => 'Python dasturlash tilini noldan o\'rganing: muhitni o\'rnatish, birinchi dastur va asosiy tushunchalar.',
            'description' => "Dasturlashni bilmaydigan, lekin o'rganmoqchi bo'lganlar uchun kurs.\n\nBu pullik kurs namunasi: birinchi dars bepul ko'rish uchun ochiq, qolganlari to'lov tasdiqlangach ochiladi.",
            'price' => 250000,
            'level' => 'beginner',
        ], [
            'Tanishuv' => [
                ['Python dasturlash asoslari — tanishuv', 'xoZK9Ert7J0', true],
                ['Python dasturlash tiliga kirish', '7XY2jCPZauQ', false],
            ],
            'Birinchi qadamlar' => [
                ['Dasturlash muhiti — Python', '9wH4sfHAPZw', false],
                ['Birinchi dastur', 'fj_GLU344bQ', false],
                ['3-dars (2-qism): Python asoslari', 'lnSMhlBJaCU', false],
            ],
        ]);

        // O'quvchi ikki bepul kursga yozilgan, ota-onasi bog'langan.
        foreach ([$math, $english] as $course) {
            $enrollment = Enrollment::firstOrNew(['course_id' => $course->id, 'user_id' => $student->id]);
            $enrollment->forceFill(['tenant_id' => $course->tenant_id, 'status' => Enrollment::STATUS_ACTIVE, 'enrolled_at' => $enrollment->enrolled_at ?? now()])->save();
        }

        ParentChildLink::updateOrCreate(
            ['parent_user_id' => $parent->id, 'child_user_id' => $student->id],
            ['relationship' => 'ona', 'status' => ParentChildLink::STATUS_ACTIVE],
        )->forceFill(['confirmed_at' => now()])->save();

        $this->command?->info('Namuna ma\'lumotlar yuklandi. Kirish: admin@eduverse.uz, dilnoza@bilim.uz, aziz@bilim.uz, jasur@eduverse.uz, nodira@eduverse.uz, sardor@eduverse.uz — parol: '.self::DEMO_PASSWORD);
        unset($admin, $python);
    }

    /** Demo parol barcha namuna hisoblar uchun: DEMO_PASSWORD. Faqat lokal/sinov muhiti uchun! */
    public const DEMO_PASSWORD = 'Demo12345';

    private function user(string $phone, string $email, string $name, bool $platformAdmin = false): User
    {
        $user = User::where('phone', $phone)->orWhere('email', $email)->first() ?? new User(['phone' => $phone]);
        $user->name = $name;
        $user->email = $email;
        $user->email_verified_at ??= now();
        $user->password ??= self::DEMO_PASSWORD;
        $user->phone_verified_at ??= now();
        $user->is_platform_admin = $platformAdmin;
        $user->save();

        return $user;
    }

    private function role(Tenant $tenant, User $user, string $role): void
    {
        if (! $user->hasTenantRole($tenant, $role)) {
            $tenant->members()->attach($user->id, ['role' => $role]);
        }
    }

    /**
     * @param  array<string, array<int, array{0: string, 1: string, 2: bool}>>  $curriculum
     */
    private function course(YouTubeService $youtube, Tenant $tenant, User $teacher, Category $category, array $attrs, array $curriculum): Course
    {
        $course = Course::withTrashed()->firstOrNew(['tenant_id' => $tenant->id, 'slug' => $attrs['slug']]);
        $course->fill($attrs + ['currency' => 'UZS', 'language' => 'uz']);
        $course->tenant_id = $tenant->id;
        $course->instructor_user_id = $teacher->id;
        $course->category_id = $category->id;
        $course->status = Course::STATUS_PUBLISHED;
        $course->published_at ??= now();
        $course->deleted_at = null;
        $course->save();

        if ($course->lessons()->exists()) {
            return $course;
        }

        $firstVideo = null;
        $s = 0;

        foreach ($curriculum as $sectionTitle => $lessons) {
            $section = new CourseSection(['title' => $sectionTitle, 'position' => ++$s]);
            $section->tenant_id = $tenant->id;
            $section->course_id = $course->id;
            $section->save();

            foreach ($lessons as $i => [$title, $videoId, $preview]) {
                $asset = $youtube->createAsset($tenant, $videoId);
                $firstVideo ??= $videoId;

                $lesson = new Lesson([
                    'title' => $title,
                    'content' => 'Video manbasi: '.($asset->author_name ? "«{$asset->author_name}» YouTube kanali" : 'YouTube').
                        ".\nAsl havola: https://www.youtube.com/watch?v={$videoId}",
                    'position' => $i + 1,
                    'is_preview' => $preview,
                ]);
                $lesson->tenant_id = $tenant->id;
                $lesson->course_id = $course->id;
                $lesson->section_id = $section->id;
                $lesson->video_asset_id = $asset->id;
                $lesson->save();
            }
        }

        if (! $course->thumbnail_url && $firstVideo) {
            $course->forceFill(['thumbnail_url' => "https://i.ytimg.com/vi/{$firstVideo}/hqdefault.jpg"])->save();
        }

        return $course;
    }
}
