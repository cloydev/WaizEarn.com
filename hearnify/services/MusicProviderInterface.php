<?php
declare(strict_types=1);

interface MusicProviderInterface
{
    public function searchTracks(string $query, int $limit = 12): array;
    public function searchPlaylists(string $query, int $limit = 8): array;
    public function getTrack(string $id): ?array;
    public function getPlaylist(string $id): ?array;
    public function getPlaylistTracks(string $id, int $limit = 20): array;
    public function getTrending(int $limit = 12): array;
    public function getStreamUrl(string $id): ?string;
    public function normalizeTrack(array $track): array;
    public function isRewardEligible(array $track): bool;
}
