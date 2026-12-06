<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Moment;
use Emberlyn\Models\MomentCollection;
use Emberlyn\Models\MomentComment;
use Emberlyn\Models\MomentMedia;
use Emberlyn\Models\MomentReaction;
use Emberlyn\Models\Pair;
use Emberlyn\Services\AnalyticsService;
use Emberlyn\Services\EventDispatcher;
use Emberlyn\Services\MediaProcessor;
use Emberlyn\Services\MediaUploader;
use Emberlyn\Services\MomentPresenter;
use Emberlyn\Services\Validator;

/**
 * Phase 3 — Moments & Memory Timeline.
 *
 * Every action re-validates that the caller is paired and that the target
 * moment belongs to that pair, so memories are couple-private by default.
 */
final class MomentsController
{
    /**
     * POST /moments/create
     */
    public function create(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();

        $errors = Validator::validate($data, [
            'title' => 'string|max:120',
            'caption' => 'string|max:5000',
            'memory_date' => 'date',
            'location_name' => 'string|max:190',
            'privacy_level' => 'in:couple,public',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $moment = Moment::create([
            'pair_id' => (int) $pair['id'],
            'created_by' => (int) $request->user['id'],
            'title' => trim((string) ($data['title'] ?? '')),
            'caption' => isset($data['caption']) && (string) $data['caption'] !== '' ? trim((string) $data['caption']) : null,
            'memory_date' => (string) ($data['memory_date'] ?? date('Y-m-d')),
            'location_name' => isset($data['location_name']) && (string) $data['location_name'] !== '' ? trim((string) $data['location_name']) : null,
            'latitude' => isset($data['latitude']) && is_numeric($data['latitude']) ? (float) $data['latitude'] : null,
            'longitude' => isset($data['longitude']) && is_numeric($data['longitude']) ? (float) $data['longitude'] : null,
            'privacy_level' => (string) ($data['privacy_level'] ?? Moment::PRIVACY_COUPLE),
            'is_milestone' => !empty($data['is_milestone']),
        ]);

        $payload = MomentPresenter::one($moment, (int) $request->user['id']);

        EventDispatcher::dispatch('memory_created', (int) $request->user['id'], (int) $pair['id'], [
            'name' => $request->user['name'] ?? 'Your partner',
            'title' => ($moment['title'] ?? '') !== '' ? $moment['title'] : 'a new memory',
            'actor_id' => (int) $request->user['id'],
        ]);
        AnalyticsService::track('memory_created', 'feature', (int) $request->user['id'], (int) $pair['id']);

        Response::success(['moment' => $payload], 'Memory created.', 201);
    }

    /**
     * GET /moments/list?view=&year=&month=&day=&collection_id=&before_date=&before_id=&limit=
     */
    public function list(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $result = Moment::listForPair([
            'pair_id' => (int) $pair['id'],
            'view' => (string) $request->input('view', 'timeline'),
            'year' => (int) $request->input('year', 0),
            'month' => (int) $request->input('month', 0),
            'day' => (int) $request->input('day', 0),
            'collection_id' => (int) $request->input('collection_id', 0),
            'before_date' => $request->input('before_date'),
            'before_id' => $request->input('before_id'),
            'limit' => (int) $request->input('limit', 20),
        ]);

        $items = MomentPresenter::many($result['rows'], (int) $request->user['id']);
        $next = null;
        if ($result['has_more'] && $items !== []) {
            $last = $items[count($items) - 1];
            $next = ['before_date' => $last['memory_date'], 'before_id' => $last['id']];
        }

        Response::success([
            'moments' => $items,
            'has_more' => $result['has_more'],
            'next_cursor' => $next,
        ]);
    }

    /**
     * GET /moments/highlights
     */
    public function highlights(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $userId = (int) $request->user['id'];
        Response::success([
            'recent' => MomentPresenter::many(Moment::highlights((int) $pair['id'], 'recent', 6), $userId),
            'top_liked' => MomentPresenter::many(Moment::highlights((int) $pair['id'], 'top_liked', 6), $userId),
            'top_commented' => MomentPresenter::many(Moment::highlights((int) $pair['id'], 'top_commented', 6), $userId),
        ]);
    }

    /**
     * GET /moments/details/{id}
     */
    public function details(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        $row = Moment::findById($id);
        if ($row === null || (int) $row['pair_id'] !== (int) $pair['id']) {
            Response::error('Moment not found.', 'MOMENT_NOT_FOUND', 404);
        }

        $media = MomentMedia::forMoments([$id])[$id] ?? [];
        $reactions = MomentReaction::forMoment($id, (int) $request->user['id']);
        $comments = MomentComment::forMoment($id, 200);
        $collections = MomentCollection::momentCollectionLinks([$id])[$id] ?? [];

        $moment = MomentPresenter::one(
            $row,
            (int) $request->user['id'],
            $media,
            ['list' => $reactions['list'], 'count' => $reactions['count']],
            count($comments),
            $collections
        );
        $moment['reactions'] = $reactions['list'];

        Response::success(['moment' => $moment, 'comments' => $comments]);
    }

    /**
     * PUT /moments/update/{id}
     */
    public function update(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        if (!Moment::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Moment not found.', 'MOMENT_NOT_FOUND', 404);
        }

        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'string|max:120',
            'caption' => 'string|max:5000',
            'memory_date' => 'date',
            'location_name' => 'string|max:190',
            'privacy_level' => 'in:couple,public',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $fields = [];
        foreach (['title', 'caption', 'memory_date', 'location_name', 'latitude', 'longitude', 'privacy_level', 'is_milestone'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = $data[$key];
            }
        }
        if (array_key_exists('is_milestone', $fields)) {
            $fields['is_milestone'] = !empty($fields['is_milestone']) ? 1 : 0;
        }

        $updated = Moment::update($id, $fields);
        if ($updated === null) {
            Response::error('Moment not found.', 'MOMENT_NOT_FOUND', 404);
        }

        $media = MomentMedia::forMoments([$id])[$id] ?? [];
        $reactions = MomentReaction::forMoments([$id])[$id] ?? ['list' => [], 'count' => 0];
        $commentCount = MomentComment::countForMoments([$id])[$id] ?? 0;
        $collections = MomentCollection::momentCollectionLinks([$id])[$id] ?? [];
        $moment = MomentPresenter::one($updated, (int) $request->user['id'], $media, $reactions, $commentCount, $collections);

        Response::success(['moment' => $moment], 'Moment updated.');
    }

    /**
     * DELETE /moments/delete/{id}
     */
    public function delete(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        if (!Moment::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Moment not found.', 'MOMENT_NOT_FOUND', 404);
        }
        foreach (MomentMedia::forMoments([$id])[$id] ?? [] as $media) {
            MediaUploader::delete($media['media_url']);
            MediaUploader::delete($media['thumbnail_url']);
        }
        Moment::delete($id); // cascades media rows, reactions, comments, collection items
        Response::success(null, 'Moment deleted.');
    }

    /**
     * POST /moments/upload  (multipart: file, moment_id, sort_order)
     */
    public function upload(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $momentId = (int) ($_POST['moment_id'] ?? 0);
        if ($momentId <= 0 || !Moment::belongsToPair($momentId, (int) $pair['id'])) {
            Response::error('Moment not found.', 'MOMENT_NOT_FOUND', 404);
        }

        $existing = MomentMedia::forMoments([$momentId])[$momentId] ?? [];
        if (count($existing) >= (int) config('moments.max_media_per_moment')) {
            Response::error('Media limit reached for this moment.', 'MEDIA_LIMIT_REACHED', 422);
        }
        $sortOrder = (int) ($_POST['sort_order'] ?? count($existing));

        // Detect the media kind first so the file lands in the right bucket
        // (images/ videos/ voice/) under storage/moments/.
        $kind = MediaUploader::detectKind();
        if ($kind === null || $kind === 'file') {
            Response::error('Only images, videos and voice notes are supported for moments.', 'FILE_TYPE_NOT_ALLOWED', 415);
        }
        $context = match ($kind) {
            'video' => 'videos',
            'audio' => 'voice',
            default => 'images',
        };

        $uploaded = MediaUploader::store('moments/' . $context);
        $mediaType = $uploaded['media_type'] === 'audio' ? 'voice' : $uploaded['media_type'];

        $filePath = MediaUploader::resolvePath($uploaded['media_url']);
        if ($filePath === null) {
            Response::error('Could not process the uploaded file.', 'STORAGE_ERROR', 500);
        }
        $destDir = dirname($filePath);
        $fileName = basename($filePath);

        $thumbnailFile = null;
        $durationMs = null;
        $width = null;
        $height = null;

        if ($mediaType === 'image') {
            $thumbnailFile = MediaProcessor::imageThumbnail(
                $filePath,
                $destDir,
                (int) config('moments.thumbnail_max_width')
            );
            $dimensions = MediaProcessor::imageDimensions($filePath);
            if ($dimensions !== null) {
                $width = $dimensions['width'];
                $height = $dimensions['height'];
            }
        } elseif ($mediaType === 'video') {
            $info = MediaProcessor::videoInfo($filePath, $destDir);
            $durationMs = $info['duration'] !== null ? (int) round($info['duration'] * 1000) : null;
            $thumbnailFile = $info['thumbnail_file'];
        }

        $thumbnailUrl = null;
        if ($thumbnailFile !== null) {
            $thumbnailUrl = str_replace('/' . $fileName, '/' . $thumbnailFile, $uploaded['media_url']);
        }

        $media = MomentMedia::create([
            'moment_id' => $momentId,
            'media_type' => $mediaType,
            'media_url' => $uploaded['media_url'],
            'thumbnail_url' => $thumbnailUrl,
            'file_size' => isset($uploaded['media_meta']['size']) ? (int) $uploaded['media_meta']['size'] : null,
            'duration_ms' => $durationMs,
            'width' => $width,
            'height' => $height,
            'sort_order' => $sortOrder,
        ]);

        Response::success(['media' => $media], 'Media uploaded.', 201);
    }

    /**
     * DELETE /moments/media/{id}
     */
    public function deleteMedia(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $mediaId = (int) $request->params['id'];
        $media = MomentMedia::findById($mediaId);
        if ($media === null) {
            Response::error('Media not found.', 'MEDIA_NOT_FOUND', 404);
        }
        if (!Moment::belongsToPair((int) $media['moment_id'], (int) $pair['id'])) {
            Response::error('Moment not found.', 'MOMENT_NOT_FOUND', 404);
        }
        MediaUploader::delete($media['media_url']);
        MediaUploader::delete($media['thumbnail_url']);
        MomentMedia::delete($mediaId);
        Response::success(null, 'Media deleted.');
    }

    /**
     * GET /moments/media/{id} — stream a media file to participants only.
     */
    public function media(Request $request): void
    {
        $this->streamMedia($request, false);
    }

    /**
     * GET /moments/thumbnail/{id} — stream a thumbnail to participants only.
     */
    public function thumbnail(Request $request): void
    {
        $this->streamMedia($request, true);
    }

    /**
     * POST /moments/react  { moment_id, reaction_type }
     */
    public function react(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, [
            'moment_id' => 'required|integer',
            'reaction_type' => 'required|string|max:16',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $momentId = (int) $data['moment_id'];
        if (!Moment::belongsToPair($momentId, (int) $pair['id'])) {
            Response::error('Moment not found.', 'MOMENT_NOT_FOUND', 404);
        }

        $reactionType = (string) $data['reaction_type'];
        $allowed = config('moments.allowed_reactions');
        if (is_array($allowed) && !in_array($reactionType, $allowed, true)) {
            Response::error('Reaction type not allowed.', 'REACTION_NOT_ALLOWED', 422);
        }

        MomentReaction::react($momentId, (int) $request->user['id'], $reactionType);
        $summary = MomentReaction::forMoment($momentId, (int) $request->user['id']);
        Response::success([
            'reaction_count' => $summary['count'],
            'my_reaction' => $summary['my'],
            'reactions' => $summary['list'],
        ], 'Reaction saved.');
    }

    /**
     * DELETE /moments/react  { moment_id }
     */
    public function unreact(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $momentId = (int) ($data['moment_id'] ?? 0);
        if ($momentId <= 0 || !Moment::belongsToPair($momentId, (int) $pair['id'])) {
            Response::error('Moment not found.', 'MOMENT_NOT_FOUND', 404);
        }
        MomentReaction::remove($momentId, (int) $request->user['id']);
        Response::success(null, 'Reaction removed.');
    }

    /**
     * POST /moments/comment  { moment_id, comment }
     */
    public function comment(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, [
            'moment_id' => 'required|integer',
            'comment' => 'required|string|max:1000',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        $momentId = (int) $data['moment_id'];
        if (!Moment::belongsToPair($momentId, (int) $pair['id'])) {
            Response::error('Moment not found.', 'MOMENT_NOT_FOUND', 404);
        }
        $comment = MomentComment::create($momentId, (int) $request->user['id'], trim((string) $data['comment']));
        Response::success(['comment' => $comment], 'Comment added.', 201);
    }

    /**
     * GET /moments/comments/{id}  (id = moment id)
     */
    public function comments(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $momentId = (int) $request->params['id'];
        if (!Moment::belongsToPair($momentId, (int) $pair['id'])) {
            Response::error('Moment not found.', 'MOMENT_NOT_FOUND', 404);
        }
        $comments = MomentComment::forMoment($momentId, 200);
        Response::success(['comments' => $comments]);
    }

    /**
     * DELETE /moments/comment/{id}  (id = comment id)
     */
    public function deleteComment(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $commentId = (int) $request->params['id'];
        $comment = MomentComment::findById($commentId);
        if ($comment === null || !Moment::belongsToPair((int) $comment['moment_id'], (int) $pair['id'])) {
            Response::error('Comment not found.', 'COMMENT_NOT_FOUND', 404);
        }
        if ((int) $comment['user_id'] !== (int) $request->user['id']) {
            Response::error('You can only delete your own comments.', 'FORBIDDEN', 403);
        }
        MomentComment::delete($commentId);
        Response::success(null, 'Comment deleted.');
    }

    private function streamMedia(Request $request, bool $thumbnail): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        $media = MomentMedia::findById($id);
        if ($media === null || !Moment::belongsToPair((int) $media['moment_id'], (int) $pair['id'])) {
            Response::error('Media not found.', 'MEDIA_NOT_FOUND', 404);
        }

        $url = $thumbnail ? $media['thumbnail_url'] : $media['media_url'];
        if ($url === null || $url === '') {
            Response::error('Media not found.', 'MEDIA_NOT_FOUND', 404);
        }
        $path = MediaUploader::resolvePath((string) $url);
        if ($path === null) {
            Response::error('Media file missing.', 'MEDIA_NOT_FOUND', 404);
        }

        $mime = mime_content_type($path);
        header('Content-Type: ' . ($mime === false ? 'application/octet-stream' : $mime));
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: private, max-age=31536000, immutable');
        readfile($path);
        exit;
    }

    /**
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function requirePair(?array $user): array
    {
        if ($user === null) {
            Response::error('Authentication required.', 'AUTH_REQUIRED', 401);
        }
        $pair = Pair::activeForUser((int) $user['id']);
        if ($pair === null) {
            Response::error('You must be paired to use moments.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
