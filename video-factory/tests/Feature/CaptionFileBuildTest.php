<?php

namespace Tests\Feature;

use App\Models\CaptionStyle;
use App\Models\TranscriptSegment;
use App\Models\User;
use App\Models\Video;
use App\Services\Caption\CaptionFileBuilderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CaptionFileBuildTest extends TestCase
{
    use RefreshDatabase;

    private function makeVideo(array $segments): Video
    {
        $video = Video::forceCreate([
            'user_id' => User::factory()->create()->id,
            'source_filename' => 'sample.mp4',
            'storage_disk' => 'local',
            'original_path' => 'videos/originals/sample.mp4',
        ]);

        foreach ($segments as $i => $segment) {
            TranscriptSegment::forceCreate([
                'video_id' => $video->id,
                'seq' => $i + 1,
                'start_ms' => $i * 1000,
                'end_ms' => ($i + 1) * 1000,
                'text_raw' => $segment['raw'],
                'text_normalized' => $segment['normalized'] ?? null,
            ]);
        }

        return $video;
    }

    private function makeStyle(): CaptionStyle
    {
        $style = new CaptionStyle;
        $style->forceFill([
            'font_family' => 'Noto Sans JP',
            'font_size' => 48,
            'font_color' => '#FFFFFF',
            'stroke_color' => '#000000',
            'stroke_width' => 3,
            'background_color' => null,
            'position_y' => 85,
            'max_lines' => 2,
            'chars_per_line' => 18,
        ]);

        return $style;
    }

    public function test_srt_numbers_stay_sequential_when_a_segment_is_empty(): void
    {
        Storage::fake('local');
        $video = $this->makeVideo([
            ['raw' => '最初の字幕'],
            ['raw' => 'えー、', 'normalized' => ''],
            ['raw' => '三つ目の字幕'],
        ]);

        $path = app(CaptionFileBuilderService::class)->buildSrt($video);

        $this->assertSame(
            "1\n00:00:00,000 --> 00:00:01,000\n最初の字幕\n\n"
            ."2\n00:00:02,000 --> 00:00:03,000\n三つ目の字幕\n\n",
            Storage::disk('local')->get($path)
        );
    }

    public function test_srt_drops_blank_lines_inside_a_segment(): void
    {
        Storage::fake('local');
        $video = $this->makeVideo([
            ['raw' => 'x', 'normalized' => "一行目\n\n二行目\n"],
        ]);

        $path = app(CaptionFileBuilderService::class)->buildSrt($video);

        $this->assertSame(
            "1\n00:00:00,000 --> 00:00:01,000\n一行目\n二行目\n\n",
            Storage::disk('local')->get($path)
        );
    }

    public function test_ass_keeps_multiline_text_on_one_dialogue_line(): void
    {
        Storage::fake('local');
        $video = $this->makeVideo([
            ['raw' => 'x', 'normalized' => "一行目です\n二行目です"],
        ]);

        $path = app(CaptionFileBuilderService::class)->buildAss($video, $this->makeStyle());
        $lines = explode("\n", trim(Storage::disk('local')->get($path)));

        $this->assertSame('Dialogue: 0,0:00:00.00,0:00:01.00,Default,,0,0,0,,一行目です\N二行目です', end($lines));
    }

    public function test_ass_does_not_treat_braces_in_text_as_override_tags(): void
    {
        Storage::fake('local');
        $video = $this->makeVideo([
            ['raw' => '{\b1}太字'],
        ]);

        $path = app(CaptionFileBuilderService::class)->buildAss($video, $this->makeStyle());
        $lines = explode("\n", trim(Storage::disk('local')->get($path)));

        $this->assertStringEndsWith(',,｛\b1｝太字', end($lines));
    }
}
