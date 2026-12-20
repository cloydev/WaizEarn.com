<?php
declare(strict_types=1);

final class LibraryService
{
    /** Sharing columns/table are added lazily so no migration is required. */
    public static function ensureShareSchema(PDO $db): void
    {
        static $done=false; if($done)return;
        // DDL implicit-commits in MySQL, so running it inside a caller's
        // transaction silently commits their half-finished work. Bail out, and
        // do NOT latch the flag — otherwise one badly-timed call would disable
        // the self-heal for the whole request.
        if($db->inTransaction())return;
        $done=true;
        try{ $db->exec("ALTER TABLE hf_playlists ADD COLUMN is_public TINYINT(1) NOT NULL DEFAULT 0"); }catch(Throwable $e){}
        try{ $db->exec("CREATE TABLE IF NOT EXISTS hf_playlist_saves (
            playlist_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(playlist_id,user_id), INDEX idx_hfps_pl(playlist_id)) ENGINE=InnoDB"); }catch(Throwable $e){}
    }

    /** Public playlists for Discover, most-saved first (the top one is 'recommended'). */
    public static function publicPlaylists(int $viewerId, int $limit = 12): array
    {
        if(!hfHasDatabase())return [];
        $db=getHearnifyDB(); self::ensureShareSchema($db);
        try{
            $q=$db->prepare("SELECT p.id,p.name,p.user_id,u.username,u.first_name,
                    (SELECT COUNT(*) FROM hf_playlist_tracks t WHERE t.playlist_id=p.id) AS track_count,
                    (SELECT COUNT(*) FROM hf_playlist_saves s WHERE s.playlist_id=p.id) AS save_count
                 FROM hf_playlists p JOIN hf_users u ON u.id=p.user_id
                 WHERE p.is_public=1 HAVING track_count>0 ORDER BY save_count DESC, p.updated_at DESC LIMIT ?");
            $q->bindValue(1,max(1,min(30,$limit)),PDO::PARAM_INT); $q->execute();
            $rows=$q->fetchAll(PDO::FETCH_ASSOC)?:[]; $out=[];
            foreach($rows as $i=>$r) $out[]=['id'=>(int)$r['id'],'name'=>(string)$r['name'],
                'owner'=>(static function (array $row): string { require_once dirname(__DIR__, 2) . '/shared/public-names.php'; return waizPublicRowName($row, false, 'Listener'); })($r),
                'mine'=>(int)$r['user_id']===$viewerId,'track_count'=>(int)$r['track_count'],
                'saves'=>(int)$r['save_count'],'recommended'=>$i===0&&(int)$r['save_count']>0];
            return $out;
        }catch(Throwable $e){ error_log('Public playlists: '.$e->getMessage()); return []; }
    }

    public function get(array $user): array
    {
        if (!hfHasDatabase()) return $this->sessionLibrary();
        $db = getHearnifyDB(); $userId = (int) $user['id'];
        $favorites = $db->prepare('SELECT track_json FROM hf_favorites WHERE user_id=? ORDER BY created_at DESC');
        $favorites->execute([$userId]);
        $albums = $db->prepare('SELECT album_json FROM hf_saved_albums WHERE user_id=? ORDER BY created_at DESC');
        $albums->execute([$userId]);
        self::ensureShareSchema($db);
        $lists = $db->prepare('SELECT id,name,created_at,COALESCE(is_public,0) AS is_public FROM hf_playlists WHERE user_id=? ORDER BY updated_at DESC, id DESC');
        $lists->execute([$userId]); $playlists = $lists->fetchAll();
        $items = $db->prepare('SELECT track_json FROM hf_playlist_tracks WHERE playlist_id=? ORDER BY position,id');
        foreach ($playlists as &$playlist) {
            $items->execute([(int) $playlist['id']]);
            $playlist['tracks'] = self::audiusOnly(array_map([$this, 'decode'], $items->fetchAll(PDO::FETCH_COLUMN)));
        }
        return [
            'favorites' => self::audiusOnly(array_map([$this, 'decode'], $favorites->fetchAll(PDO::FETCH_COLUMN))),
            'albums' => self::audiusOnly(array_map([$this, 'decode'], $albums->fetchAll(PDO::FETCH_COLUMN))),
            'playlists' => $playlists,
        ];
    }

    /**
     * Audius is the only catalogue (listener uploads were removed 2026-09-11).
     * Old upload rows stay in the tables untouched, but a saved song that can
     * no longer play is hidden rather than shown as a dead row.
     */
    private static function audiusOnly(array $items): array
    {
        return array_values(array_filter($items, static fn($item) =>
            is_array($item) && ($item['provider'] ?? '') === 'audius'));
    }

    /**
     * Is this album already in the listener's library?
     *
     * `toggle_album` is a toggle, so the dispatcher has to know which HALF of
     * the toggle it is about to run before it decides whether to ask for an ad.
     * Charging an ad to REMOVE a saved album would be indefensible. Anything it
     * cannot answer (no DB, malformed album) is reported as "already saved", so
     * an unknown case falls through WITHOUT an ad rather than demanding one.
     */
    public function albumAlreadySaved(array $user, mixed $album): bool
    {
        if (!hfHasDatabase() || !is_array($album)) return true;
        $provider = (string) ($album['provider'] ?? '');
        $albumId  = (string) ($album['collection_id'] ?? '');
        if ($provider === '' || $albumId === '') return true;
        try {
            $stmt = getHearnifyDB()->prepare(
                'SELECT 1 FROM hf_saved_albums WHERE user_id=? AND provider=? AND album_id=? LIMIT 1');
            $stmt->execute([(int) $user['id'], $provider, $albumId]);
            return (bool) $stmt->fetchColumn();
        } catch (Throwable $e) {
            return true;                       // fail open: never gate on an error
        }
    }

    /** Decide whether this particular library write adds something new. */
    public function needsRewardedAd(array $user, array $input): bool
    {
        if (!hfHasDatabase() || (int) (hfSettings()['library_ad_enabled'] ?? 1) !== 1) return false;
        $db = getHearnifyDB();
        $uid = (int) ($user['id'] ?? 0);
        $op = (string) ($input['operation'] ?? '');
        if ($op === 'toggle_favorite') {
            $track = $this->track($input['track'] ?? []);
            $q = $db->prepare('SELECT 1 FROM hf_favorites WHERE user_id=? AND provider=? AND track_id=? LIMIT 1');
            $q->execute([$uid, $track['provider'], $track['track_id']]);
            return !$q->fetchColumn();
        }
        if ($op === 'toggle_album') return !$this->albumAlreadySaved($user, $input['album'] ?? []);
        if ($op === 'add_to_playlist') {
            $id = $this->ownedPlaylist($db, $uid, (int) ($input['playlist_id'] ?? 0));
            $track = $this->track($input['track'] ?? []);
            $q = $db->prepare('SELECT 1 FROM hf_playlist_tracks WHERE playlist_id=? AND provider=? AND track_id=? LIMIT 1');
            $q->execute([$id, $track['provider'], $track['track_id']]);
            return !$q->fetchColumn();
        }
        if ($op === 'save_public_playlist') {
            self::ensureShareSchema($db);
            $sourceId = (int) ($input['playlist_id'] ?? 0);
            $q = $db->prepare('SELECT user_id FROM hf_playlists WHERE id=? AND is_public=1');
            $q->execute([$sourceId]);
            $owner = $q->fetchColumn();
            if ($owner === false) throw new DomainException('PLAYLIST_NOT_PUBLIC');
            if ((int) $owner === $uid) throw new DomainException('PLAYLIST_ALREADY_YOURS');
            return true;
        }
        return false;
    }

    public function mutate(array $user, array $input): array
    {
        $operation = (string) ($input['operation'] ?? '');
        if (!hfHasDatabase()) return $this->mutateSession($operation, $input);
        $db = getHearnifyDB(); $userId = (int) $user['id'];
        if ($operation === 'toggle_favorite') {
            $track = $this->track($input['track'] ?? []); $key = $track['provider'] . ':' . $track['track_id'];
            $delete = $db->prepare('DELETE FROM hf_favorites WHERE user_id=? AND provider=? AND track_id=?');
            $delete->execute([$userId,$track['provider'],$track['track_id']]);
            if ($delete->rowCount() === 0) { $insert=$db->prepare('INSERT INTO hf_favorites(user_id,provider,track_id,track_json,created_at) VALUES(?,?,?,?,NOW())'); $insert->execute([$userId,$track['provider'],$track['track_id'],$this->encode($track)]); $saved=true; } else $saved=false;
            return ['saved'=>$saved,'key'=>$key,'library'=>$this->get($user)];
        }
        if ($operation === 'toggle_album') {
            $album = $this->album($input['album'] ?? []);
            $delete=$db->prepare('DELETE FROM hf_saved_albums WHERE user_id=? AND provider=? AND album_id=?');$delete->execute([$userId,$album['provider'],$album['collection_id']]);
            if($delete->rowCount()===0){$insert=$db->prepare('INSERT INTO hf_saved_albums(user_id,provider,album_id,album_json,created_at) VALUES(?,?,?,?,NOW())');$insert->execute([$userId,$album['provider'],$album['collection_id'],$this->encode($album)]);$saved=true;}else $saved=false;
            return ['saved'=>$saved,'library'=>$this->get($user)];
        }
        if ($operation === 'rename_playlist') {
            $id=$this->ownedPlaylist($db,$userId,(int)($input['playlist_id']??0));
            $name=trim((string)($input['name']??'')); if($name===''||mb_strlen($name)>80) throw new DomainException('INVALID_PLAYLIST_NAME');
            $db->prepare('UPDATE hf_playlists SET name=?,updated_at=NOW() WHERE id=?')->execute([$name,$id]);
            return ['library'=>$this->get($user)];
        }
        if ($operation === 'set_playlist_visibility') {
            $id=$this->ownedPlaylist($db,$userId,(int)($input['playlist_id']??0));
            self::ensureShareSchema($db);
            $db->prepare('UPDATE hf_playlists SET is_public=?,updated_at=NOW() WHERE id=?')->execute([!empty($input['public'])?1:0,$id]);
            return ['library'=>$this->get($user)];
        }
        if ($operation === 'save_public_playlist') {
            self::ensureShareSchema($db);
            $sourceId=(int)($input['playlist_id']??0);
            $row=$db->prepare('SELECT id,user_id,name FROM hf_playlists WHERE id=? AND is_public=1');
            $row->execute([$sourceId]); $source=$row->fetch(PDO::FETCH_ASSOC);
            if(!$source) throw new DomainException('PLAYLIST_NOT_PUBLIC');
            if((int)$source['user_id']===$userId) throw new DomainException('PLAYLIST_ALREADY_YOURS');
            $db->prepare('INSERT INTO hf_playlists(user_id,name,created_at,updated_at) VALUES(?,?,NOW(),NOW())')
               ->execute([$userId,mb_substr((string)$source['name'],0,80)]);
            $copyId=(int)$db->lastInsertId();
            $db->prepare('INSERT INTO hf_playlist_tracks(playlist_id,provider,track_id,track_json,position,created_at)
                          SELECT ?,provider,track_id,track_json,position,NOW() FROM hf_playlist_tracks WHERE playlist_id=?')
               ->execute([$copyId,$sourceId]);
            $db->prepare('INSERT INTO hf_playlist_saves(playlist_id,user_id,created_at) VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE created_at=created_at')
               ->execute([$sourceId,$userId]);
            return ['playlist_id'=>$copyId,'library'=>$this->get($user)];
        }
        if ($operation === 'reorder_playlist') {
            // Reorders only THIS user's playlist row; a saved copy is a separate
            // row, so a listener re-ordering their copy never touches the owner's.
            $id=$this->ownedPlaylist($db,$userId,(int)($input['playlist_id']??0));
            $order=array_values(array_filter(array_map('strval',(array)($input['order']??[]))));
            $position=0;
            $update=$db->prepare('UPDATE hf_playlist_tracks SET position=? WHERE playlist_id=? AND provider=? AND track_id=?');
            foreach($order as $key){ $parts=explode(':',$key,2); if(count($parts)!==2)continue;
                $update->execute([$position++,$id,$parts[0],$parts[1]]); }
            $db->prepare('UPDATE hf_playlists SET updated_at=NOW() WHERE id=?')->execute([$id]);
            return ['library'=>$this->get($user)];
        }
        if ($operation === 'create_playlist') {
            $name=trim((string)($input['name']??'')); if($name===''||mb_strlen($name)>80) throw new DomainException('INVALID_PLAYLIST_NAME');
            $stmt=$db->prepare('INSERT INTO hf_playlists(user_id,name,created_at,updated_at) VALUES(?,?,NOW(),NOW())');$stmt->execute([$userId,$name]);
            return ['playlist_id'=>(int)$db->lastInsertId(),'library'=>$this->get($user)];
        }
        if ($operation === 'delete_playlist') {
            $id=$this->ownedPlaylist($db,$userId,(int)($input['playlist_id']??0));$stmt=$db->prepare('DELETE FROM hf_playlists WHERE id=?');$stmt->execute([$id]);
            return ['library'=>$this->get($user)];
        }
        if ($operation === 'add_to_playlist') {
            $id=$this->ownedPlaylist($db,$userId,(int)($input['playlist_id']??0));$track=$this->track($input['track']??[]);
            $position=(int)$db->query('SELECT COALESCE(MAX(position),0)+1 FROM hf_playlist_tracks WHERE playlist_id='.(int)$id)->fetchColumn();
            $stmt=$db->prepare('INSERT INTO hf_playlist_tracks(playlist_id,provider,track_id,track_json,position,created_at) VALUES(?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE track_json=VALUES(track_json)');$stmt->execute([$id,$track['provider'],$track['track_id'],$this->encode($track),$position]);
            $db->prepare('UPDATE hf_playlists SET updated_at=NOW() WHERE id=?')->execute([$id]); return ['library'=>$this->get($user)];
        }
        throw new DomainException('INVALID_LIBRARY_ACTION');
    }

    private function sessionLibrary(): array
    {
        $_SESSION['hf_library'] ??= ['favorites'=>[],'albums'=>[],'playlists'=>[],'next_id'=>1];
        $library=$_SESSION['hf_library']; unset($library['next_id']); return $library;
    }

    private function mutateSession(string $operation, array $input): array
    {
        $_SESSION['hf_library'] ??= ['favorites'=>[],'albums'=>[],'playlists'=>[],'next_id'=>1]; $lib=&$_SESSION['hf_library'];
        if($operation==='toggle_favorite'){$track=$this->track($input['track']??[]);$key=$track['provider'].':'.$track['track_id'];$found=false;foreach($lib['favorites'] as $i=>$item){if($item['provider'].':'.$item['track_id']===$key){array_splice($lib['favorites'],$i,1);$found=true;break;}}if(!$found)array_unshift($lib['favorites'],$track);$saved=!$found;}
        elseif($operation==='toggle_album'){$album=$this->album($input['album']??[]);$key=$album['provider'].':'.$album['collection_id'];$found=false;foreach($lib['albums'] as $i=>$item){if($item['provider'].':'.$item['collection_id']===$key){array_splice($lib['albums'],$i,1);$found=true;break;}}if(!$found)array_unshift($lib['albums'],$album);$saved=!$found;}
        elseif($operation==='create_playlist'){$name=trim((string)($input['name']??''));if($name===''||mb_strlen($name)>80)throw new DomainException('INVALID_PLAYLIST_NAME');$id=$lib['next_id']++;array_unshift($lib['playlists'],['id'=>$id,'name'=>$name,'tracks'=>[]]);}
        elseif($operation==='delete_playlist'){$id=(int)($input['playlist_id']??0);$lib['playlists']=array_values(array_filter($lib['playlists'],fn($p)=>(int)$p['id']!==$id));}
        elseif($operation==='add_to_playlist'){$id=(int)($input['playlist_id']??0);$track=$this->track($input['track']??[]);$matched=false;foreach($lib['playlists'] as &$p){if((int)$p['id']===$id){$matched=true;$key=$track['provider'].':'.$track['track_id'];$p['tracks']=array_values(array_filter($p['tracks'],fn($t)=>$t['provider'].':'.$t['track_id']!==$key));$p['tracks'][]=$track;}}if(!$matched)throw new DomainException('PLAYLIST_NOT_FOUND');}
        elseif($operation==='rename_playlist'){$id=(int)($input['playlist_id']??0);$name=trim((string)($input['name']??''));if($name===''||mb_strlen($name)>80)throw new DomainException('INVALID_PLAYLIST_NAME');$hit=false;foreach($lib['playlists'] as &$p){if((int)$p['id']===$id){$p['name']=$name;$hit=true;}}unset($p);if(!$hit)throw new DomainException('PLAYLIST_NOT_FOUND');}
        elseif($operation==='set_playlist_visibility'){$id=(int)($input['playlist_id']??0);$hit=false;foreach($lib['playlists'] as &$p){if((int)$p['id']===$id){$p['is_public']=!empty($input['public'])?1:0;$hit=true;}}unset($p);if(!$hit)throw new DomainException('PLAYLIST_NOT_FOUND');}
        elseif($operation==='reorder_playlist'){$id=(int)($input['playlist_id']??0);$order=(array)($input['order']??[]);$hit=false;
            foreach($lib['playlists'] as &$p){if((int)$p['id']===$id){$byKey=[];foreach($p['tracks'] as $t)$byKey[$t['provider'].':'.$t['track_id']]=$t;$sorted=[];foreach($order as $k){if(isset($byKey[$k])){$sorted[]=$byKey[$k];unset($byKey[$k]);}}foreach($byKey as $t)$sorted[]=$t;$p['tracks']=$sorted;$hit=true;}}unset($p);
            if(!$hit)throw new DomainException('PLAYLIST_NOT_FOUND');}
        elseif($operation==='save_public_playlist'){throw new DomainException('PLAYLIST_NOT_PUBLIC');}
        else throw new DomainException('INVALID_LIBRARY_ACTION');
        $result=['library'=>$this->sessionLibrary()]; if(isset($saved))$result['saved']=$saved;if(isset($id))$result['playlist_id']=$id;return $result;
    }

    private function track(mixed $value): array { if(!is_array($value))throw new DomainException('INVALID_TRACK');$track=array_intersect_key($value,array_flip(['provider','track_id','title','artist','artwork_url','duration','stream_url','genre','is_streamable','reward_eligible','restriction_reason','accent']));if(empty($track['provider'])||empty($track['track_id']))throw new DomainException('INVALID_TRACK');return $track; }
    private function album(mixed $value): array { if(!is_array($value))throw new DomainException('INVALID_ALBUM');$album=array_intersect_key($value,array_flip(['provider','collection_id','title','artist','artwork_url','is_album','track_count']));if(empty($album['provider'])||empty($album['collection_id']))throw new DomainException('INVALID_ALBUM');return $album; }
    private function ownedPlaylist(PDO $db,int $userId,int $id): int {$stmt=$db->prepare('SELECT id FROM hf_playlists WHERE id=? AND user_id=?');$stmt->execute([$id,$userId]);$owned=(int)$stmt->fetchColumn();if(!$owned)throw new DomainException('PLAYLIST_NOT_FOUND');return $owned;}
    private function encode(array $value): string { return (string) json_encode($value,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE); }
    private function decode(string $value): ?array { $data=json_decode($value,true);return is_array($data)?$data:null; }
}
