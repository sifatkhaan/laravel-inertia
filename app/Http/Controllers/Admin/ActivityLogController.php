<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\ArtistRegistration;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

class ActivityLogController extends Controller
{
    private const LOGS = ['changes', 'security'];

    public function index(Request $request)
    {
        $log = in_array($request->input('log'), self::LOGS, true) ? $request->input('log') : null;

        $activities = Activity::query()
            ->with(['causer', 'subject'])
            ->when($log, fn ($q) => $q->where('log_name', $log))
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Activity $activity) => $this->present($activity));

        return inertia('Admin/ActivityLog', [
            'activities' => $activities,
            'log' => $log,
        ]);
    }

    /** One row for the table: who, what, when, and old -> new for each changed field. */
    private function present(Activity $activity): array
    {
        $properties = $activity->properties;
        $old = (array) $properties->get('old', []);
        $new = (array) $properties->get('attributes', []);

        $changes = collect(array_unique(array_merge(array_keys($old), array_keys($new))))
            ->map(fn ($field) => [
                'field' => $field,
                'old' => $this->display($old[$field] ?? null),
                'new' => $this->display($new[$field] ?? null),
            ])->values();

        return [
            'id' => $activity->id,
            'log' => $activity->log_name,
            'event' => $activity->event ?? $activity->description,
            'at' => $activity->created_at?->toIso8601String(),
            'causer' => $activity->causer?->name,
            'subject' => $this->subject($activity),
            'changes' => $changes,
            'details' => collect($properties->except(['old', 'attributes']))
                ->map(fn ($value) => $this->display($value))->all(),
        ];
    }

    private function subject(Activity $activity): ?array
    {
        if (!$activity->subject_type) {
            return null;
        }
        /** @var Model|null $model */
        $model = $activity->subject;
        $type = class_basename($activity->subject_type);

        $name = match (true) {
            $model instanceof Artwork => $model->title,
            $model instanceof ArtworkVariant => $model->artwork?->title,
            $model instanceof ArtistProfile => $model->display_name,
            $model instanceof User => $model->name,
            $model instanceof Category => $model->name,
            $model instanceof Setting => $model->key,
            $model instanceof Coupon => $model->code,
            $model instanceof ArtistRegistration => $model->artist?->display_name,
            default => null,
        };

        return [
            'type' => $type,
            'id' => $activity->subject_id,
            'name' => $name,
            // Link to the public page where there is one.
            'url' => $model instanceof Artwork ? $model->publicUrl(false) : null,
        ];
    }

    private function display(mixed $value): ?string
    {
        return match (true) {
            $value === null || $value === '' => null,
            is_bool($value) => $value ? 'yes' : 'no',
            is_array($value) && array_is_list($value) => implode(', ', $value),
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE),
            default => (string) $value,
        };
    }
}
