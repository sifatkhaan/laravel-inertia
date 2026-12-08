<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** NID check for an artist. Number and birth date encrypted; card photos encrypted on the "kyc" disk. */
class ArtistVerification extends Model
{
    use RecordsActivity;

    public const SIDES = ['front', 'back'];

    protected $guarded = ['id', 'artist_profile_id', 'status', 'verified_by', 'verified_at', 'note',
        'nid_last4', 'nid_fingerprint', 'documents'];

    protected $hidden = ['nid_number', 'date_of_birth', 'nid_fingerprint', 'documents'];

    protected function casts(): array
    {
        return [
            'nid_number' => 'encrypted',
            'date_of_birth' => 'encrypted',
            'documents' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    /** Never the number, date of birth or file paths. */
    protected function activityAttributes(): array
    {
        return ['status', 'name_on_nid', 'nid_last4', 'verified_by', 'verified_at'];
    }

    protected static function booted(): void
    {
        static::saving(function (ArtistVerification $verification) {
            if ($verification->isDirty('nid_number')) {
                $number = preg_replace('/\D/', '', (string) $verification->nid_number);
                $verification->nid_last4 = substr($number, -4);
                $verification->nid_fingerprint = self::fingerprint($number);
            }
            // Anything the artist changes has to be checked again.
            if ($verification->isDirty(['nid_number', 'name_on_nid', 'date_of_birth', 'documents'])) {
                $verification->forceFill(['status' => 'pending', 'verified_by' => null, 'verified_at' => null]);
            }
        });
    }

    public static function fingerprint(string $number): string
    {
        return hash_hmac('sha256', 'nid|' . preg_replace('/\D/', '', $number), (string) config('app.key'));
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class, 'artist_profile_id');
    }

    public function document(string $side): ?array
    {
        return $this->documents[$side] ?? null;
    }

    public function isComplete(): bool
    {
        return filled($this->nid_number) && filled($this->date_of_birth)
            && collect(self::SIDES)->every(fn ($side) => $this->document($side) !== null);
    }

    public function maskedNumber(): string
    {
        return '•••• ' . $this->nid_last4;
    }

    /** Other artists who gave the same NID. */
    public function duplicates()
    {
        return static::where('nid_fingerprint', $this->nid_fingerprint)
            ->where('artist_profile_id', '!=', $this->artist_profile_id);
    }
}
