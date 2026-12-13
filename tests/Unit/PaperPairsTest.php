<?php

namespace Tests\Unit;

use App\Services\Exams\Papers;
use PHPUnit\Framework\TestCase;

class PaperPairsTest extends TestCase
{
    private function pairs(string ...$names): array
    {
        return array_column(Papers::pairs(array_map(fn ($n, $i) => ['id' => $i + 1, 'name' => $n, 'optional' => false], $names, array_keys($names))), 'name');
    }

    public function test_first_and_second_papers_are_found_by_name(): void
    {
        $this->assertSame(['Bangla'], $this->pairs('Bangla 1st', 'Bangla 2nd'));
        $this->assertSame(['English'], $this->pairs('English 2nd Paper', 'English 1st Paper'));
        $this->assertSame(['বাংলা'], $this->pairs('বাংলা ১ম পত্র', 'বাংলা ২য় পত্র'));
        $this->assertSame(['Physics'], $this->pairs('Physics Paper I', 'Physics Paper II'));
        $this->assertSame(['Bangla'], $this->pairs('Bangla-1', 'Bangla-2'));
    }

    public function test_other_subjects_are_left_alone(): void
    {
        $this->assertSame([], $this->pairs('Bangla 1st', 'English 2nd'));
        $this->assertSame([], $this->pairs('Mathematics', 'Higher Mathematics', 'ICT', 'Hindi', 'Science'));
    }
}
