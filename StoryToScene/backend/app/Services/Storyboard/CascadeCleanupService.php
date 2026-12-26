<?php

namespace App\Services\Storyboard;

use App\Models\Episode;
use App\Models\Scene;
use App\Models\ScriptLine;
use App\Models\ScriptVersion;
use App\Models\Storyboard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dọn dẹp an toàn các khóa ngoại vòng tròn và bảng con (RESTRICT) trước khi xóa
 * shot, storyboard, episode hoặc project asset để tránh lỗi SQLSTATE 1451.
 */
class CascadeCleanupService
{
    /**
     * @param  Collection<int, int|string>|array<int, int|string>  $shotIds
     */
    public function deleteShots(Collection|array $shotIds): void
    {
        $ids = collect($shotIds)->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }

        // Gỡ circular FKs từ bảng shots trước khi xóa các bảng variant/audio con
        DB::table('shots')
            ->whereIn('id', $ids)
            ->update([
                'active_image_variant_id' => null,
                'active_video_variant_id' => null,
                'active_audio_id' => null,
                'speaker_asset_id' => null,
            ]);

        DB::table('shot_assets')->whereIn('shot_id', $ids)->delete();
        // shot_video_variants tham chiếu source_image_variant_id -> xóa trước shot_image_variants
        DB::table('shot_video_variants')->whereIn('shot_id', $ids)->delete();
        DB::table('shot_image_variants')->whereIn('shot_id', $ids)->delete();
        DB::table('shot_audios')->whereIn('shot_id', $ids)->delete();
        DB::table('shots')->whereIn('id', $ids)->delete();
    }

    public function deleteStoryboard(Storyboard $storyboard): void
    {
        $this->deleteShots($storyboard->shots()->pluck('id'));
        DB::table('final_video_renders')->where('storyboard_id', $storyboard->id)->delete();
        $storyboard->delete();
    }

    public function deleteEpisode(Episode $episode): void
    {
        Storyboard::where('episode_id', $episode->id)
            ->get()
            ->each(fn (Storyboard $storyboard) => $this->deleteStoryboard($storyboard));

        // Gỡ các liên kết nullable trỏ tới episode_id (RESTRICT mặc định)
        DB::table('chapters')->where('episode_id', $episode->id)->update(['episode_id' => null]);
        DB::table('ai_conversations')->where('episode_id', $episode->id)->update(['episode_id' => null]);

        $episode->update(['active_script_version_id' => null]);

        $versionIds = $episode->scriptVersions()->pluck('id');
        if ($versionIds->isNotEmpty()) {
            Storyboard::whereIn('script_version_id', $versionIds)
                ->get()
                ->each(fn (Storyboard $storyboard) => $this->deleteStoryboard($storyboard));

            ScriptVersion::whereIn('restored_from_version_id', $versionIds)
                ->update(['restored_from_version_id' => null]);

            $sceneIds = Scene::whereIn('script_version_id', $versionIds)->pluck('id');
            if ($sceneIds->isNotEmpty()) {
                ScriptLine::whereIn('scene_id', $sceneIds)->delete();
                Scene::whereIn('id', $sceneIds)->delete();
            }

            ScriptVersion::whereIn('id', $versionIds)->delete();
        }

        $episode->delete();
    }

    public function deleteAssetReferences(int $assetId): void
    {
        DB::table('shot_assets')->where('asset_id', $assetId)->delete();
        DB::table('shots')->where('speaker_asset_id', $assetId)->update(['speaker_asset_id' => null]);
        DB::table('scenes')->where('location_asset_id', $assetId)->update(['location_asset_id' => null]);
    }
}
