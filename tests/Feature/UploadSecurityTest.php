<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Services\Catalog\ProductMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class UploadSecurityTest extends TestCase
{
    public function test_image_rules_reject_scripts_svg_disguises_and_oversized_pictures(): void
    {
        $bad = [
            UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;'),
            UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo 1;'),
            UploadedFile::fake()->createWithContent('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'),
            UploadedFile::fake()->image('huge.png', 9000, 10),
        ];
        foreach ([Category::IMAGE_RULES['image'], ProductMedia::PHOTO_RULES] as $rules) {
            foreach ($bad as $file) {
                $this->assertTrue(Validator::make(['f' => $file], ['f' => $rules])->fails(), $file->getClientOriginalName());
            }
            $this->assertFalse(Validator::make(['f' => UploadedFile::fake()->image('ok.jpg', 600, 600)], ['f' => $rules])->fails());
        }
    }
}
