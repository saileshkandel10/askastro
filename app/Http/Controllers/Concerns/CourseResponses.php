<?php

namespace App\Http\Controllers\Concerns;

use App\Modules\Courses\Exceptions\CourseException;
use App\Modules\Courses\Models\CourseLesson;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Web Courses actions: JSON envelope for XHR, redirect+flash for Inertia. */
trait CourseResponses
{
    protected function courseOk(Request $request, mixed $data, ?string $redirectTo = null, ?string $message = null, int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['success' => true, 'data' => $data, 'message' => $message], $status);
        }

        return redirect()->to($redirectTo ?: url()->previous())->with('success', $message);
    }

    protected function courseFail(Request $request, \Throwable $e): JsonResponse|RedirectResponse
    {
        [$code, $message, $status] = match (true) {
            $e instanceof CourseException => [$e->errorCode, $e->getMessage(), $e->status],
            $e instanceof InsufficientFundsException => ['insufficient_funds', __('app.courses.errors.insufficient_funds'), 422],
            default => throw $e,
        };
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['success' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
        }

        return back()->withInput()->withErrors(['courses' => $message]);
    }

    /** Expiring signed URL for a private lesson file (video/PDF). */
    protected function lessonFileUrl(CourseLesson $lesson): ?string
    {
        if (! $lesson->file_path || ! in_array($lesson->type, ['video_upload', 'pdf'], true)) {
            return null;
        }
        $minutes = (int) app(SettingsService::class)->get('courses.signed_url_minutes', 60);

        return URL::temporarySignedRoute('courses.lessons.file', now()->addMinutes(max(1, $minutes)), ['lesson' => $lesson->id]);
    }

    /**
     * Stream a private lesson file with HTTP Range support (206) so
     * uploaded video can seek. Authorization is checked by the caller
     * before this runs; the signed URL expiry is enforced by middleware.
     * This is access control, not DRM: an authorized viewer can still
     * capture what they can play.
     */
    protected function streamLessonFile(Request $request, CourseLesson $lesson): StreamedResponse
    {
        $disk = Storage::disk($lesson->file_disk ?: 'local');
        abort_unless($lesson->file_path && $disk->exists($lesson->file_path), 404);
        $mime = $lesson->file_mime ?: $disk->mimeType($lesson->file_path) ?: 'application/octet-stream';
        $size = $disk->size($lesson->file_path);
        $disposition = $lesson->type === 'pdf' ? 'inline' : 'inline';
        $filename = $lesson->file_original_name ?: basename($lesson->file_path);

        $range = $request->header('Range');
        $start = 0;
        $end = $size - 1;
        $status = 200;
        if ($range && preg_match('/bytes=(\d*)-(\d*)/', $range, $m)) {
            if ($m[1] === '' && $m[2] !== '') {
                $start = max(0, $size - (int) $m[2]);
            } else {
                $start = (int) $m[1];
                $end = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);
            }
            if ($start > $end || $start >= $size) {
                return response()->stream(fn () => null, 416, [
                    'Content-Range' => 'bytes */'.$size,
                    'Accept-Ranges' => 'bytes',
                ]);
            }
            $status = 206;
        }
        $length = $end - $start + 1;

        return response()->stream(function () use ($disk, $lesson, $start, $length) {
            $stream = $disk->readStream($lesson->file_path);
            if (! is_resource($stream)) {
                return;
            }
            if ($start > 0) {
                fseek($stream, $start);
            }
            $remaining = $length;
            while ($remaining > 0 && ! feof($stream)) {
                $chunk = fread($stream, min(8192, $remaining));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                echo $chunk;
                $remaining -= strlen($chunk);
                flush();
            }
            fclose($stream);
        }, $status, array_filter([
            'Content-Type' => $mime,
            'Content-Length' => (string) $length,
            'Accept-Ranges' => 'bytes',
            'Content-Range' => $status === 206 ? "bytes {$start}-{$end}/{$size}" : null,
            'Content-Disposition' => $disposition.'; filename="'.str_replace('"', '', $filename).'"',
            'Cache-Control' => 'private, no-store',
        ]));
    }
}
