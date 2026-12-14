<?php
namespace Database\Factories;
use App\Modules\Astrologers\Models\AstrologerDocument;
use App\Modules\Astrologers\Models\AstrologerProfile;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<AstrologerDocument> */
class AstrologerDocumentFactory extends Factory
{
    protected $model = AstrologerDocument::class;
    public function definition(): array
    {
        return ['astrologer_profile_id'=>AstrologerProfile::factory(),'type'=>'certificate','original_name'=>'certificate.pdf','path'=>'astrologer-documents/'.fake()->uuid().'.pdf','mime_type'=>'application/pdf','size_bytes'=>1024,'verification_status'=>'pending'];
    }
    
}
