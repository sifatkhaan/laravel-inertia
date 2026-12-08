<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Where an artist's money is sent. The account number is encrypted in the database. */
class PayoutMethod extends Model
{
    use RecordsActivity;

    public const WALLETS = ['bkash', 'nagad', 'rocket'];

    public const TYPES = [...self::WALLETS, 'bank'];

    protected $guarded = ['id', 'artist_profile_id', 'verified_at', 'account_last4', 'account_fingerprint'];

    protected $hidden = ['account_number', 'account_fingerprint'];

    protected function casts(): array
    {
        return ['account_number' => 'encrypted', 'is_default' => 'boolean', 'verified_at' => 'datetime'];
    }

    /** Only the last 4 digits are logged; the number itself never reaches the log. */
    protected function activityAttributes(): array
    {
        return ['type', 'account_name', 'account_last4', 'bank_name', 'branch_name', 'routing_number', 'is_default', 'verified_at'];
    }

    protected static function booted(): void
    {
        static::saving(function (PayoutMethod $method) {
            if ($method->isDirty(['account_number', 'type'])) {
                $number = preg_replace('/\D/', '', (string) $method->account_number);
                $method->account_last4 = substr($number, -4);
                $method->account_fingerprint = self::fingerprint($method->type, $number);
                // A changed account has to be checked again before money is sent to it.
                $method->verified_at = null;
            }
        });
    }

    /** Keyed hash of the account: equal for the same account, useless without the app key. */
    public static function fingerprint(string $type, string $number): string
    {
        $kind = $type === 'bank' ? 'bank' : 'wallet'; // the same mobile number can be bKash and Nagad

        return hash_hmac('sha256', $kind . '|' . preg_replace('/\D/', '', $number), (string) config('app.key'));
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class, 'artist_profile_id');
    }

    public function isWallet(): bool
    {
        return in_array($this->type, self::WALLETS, true);
    }

    /** For screens: only the last 4 digits. */
    public function maskedNumber(): string
    {
        return '•••• ' . $this->account_last4;
    }

    /** Other artists' accounts with the same number (a sign of fraud or a shared account). */
    public function duplicates()
    {
        return static::where('account_fingerprint', $this->account_fingerprint)
            ->where('artist_profile_id', '!=', $this->artist_profile_id);
    }
}
