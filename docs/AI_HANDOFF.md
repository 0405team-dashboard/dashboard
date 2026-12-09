# 음악 추천 대시보드: AI 인수인계 문서

> 이 문서는 **다른 AI(ChatGPT, Gemini, Claude 등)가 이 프로젝트를 이어서 작업할 수 있도록** 만든 문서입니다.
> 새 대화를 시작할 때 이 파일 전체를 붙여 넣고 "이 문서를 읽고 이어서 도와줘"라고 하면 됩니다.
> 비밀번호·토큰·API 키는 일부러 넣지 않았습니다. (마지막 갱신: 2026-12-03)

---

## 0. AI에게 주는 작업 규칙 (꼭 지킬 것)

1. **항상 한국어 존댓말**로 답하고, 영어로 답하지 않는다.
2. 사용자(김민성)는 웹 프로그래밍을 배우는 2학년 학생이다. **초보자도 이해할 수 있게** 쉬운 말로 설명하고, 전문 용어에는 짧은 풀이를 붙인다.
3. 코드 주석도 **한국어로, 초보자용으로** 쓴다. (기존 파일들이 모두 그렇게 되어 있음)
4. 결과를 말할 때는 "무엇을 바꿨는지 → 화면에서 어떻게 보이는지 → 사용자가 할 일(명령어)" 순서로 짧게 정리한다.
5. 비밀값(`config.php`, `spotify_config.php`의 내용, ngrok 토큰, Tailscale 키, 비밀번호)은 **절대 출력하거나 GitHub에 올리라고 하지 않는다.**
6. 사용자가 고친 파일을 GitHub에 올릴 때는 아래 명령어를 안내한다. (노트북 PowerShell)
   또는 노트북의 `_backup\push_now.bat`을 더블클릭하면 `git add -A` → 커밋(메시지는 `_backup\commit_msg.txt`) → pull → push 를 한 번에 하고 결과를 `_backup\push_log.txt`에 남긴다. (커밋 메시지 파일을 먼저 고쳐 둘 것)
   ```
   cd C:\xampp\htdocs\music-dashboard
   git add -A
   git commit -m "변경 내용 요약"
   git pull --rebase origin main
   git push
   ```
7. 새 기능을 만들면 `README.md`의 "사이트 기능"과 "파일 설명" 표도 같이 고친다.

---

## 1. 프로젝트 개요

| 항목 | 내용 |
|---|---|
| 이름 | 청취 기록 기반 음악 추천 대시보드 |
| 팀 | 공사공오 (팀장 김민성, GitHub `evening0728`) / 팀원 kangms12, 박준열 등 |
| 과목 | 동의대 응용소프트웨어공학 2학년, 2026년 2학기 웹서버 (PHP·MySQL) |
| 발표 | 2026년 12월 9~10일 |
| 한 줄 설명 | 여러 플랫폼(유튜브·스포티파이·애플뮤직·CSV)의 청취 기록을 넣으면 장르·가수 취향을 분석해서 곡·플레이리스트·아티스트를 추천하는 웹사이트 |
| 과제 조건 | 가상 데이터 사용 허용 (그래서 가상 사용자 기능이 있음) |

---

## 2. 서버 구성 (중요)

- **서버는 팀장의 노트북**이다. (Windows, 사용자 폴더 `kyh26`, 컴퓨터 이름 laptop-on15110l)
  - 데스크톱(desktop-cdflq4f)은 서버가 아니다. 예전 복사본만 있으니 거기서 고치면 안 된다.
- 코드 위치: `C:\xampp\htdocs\music-dashboard`
- XAMPP: **MySQL만 켠다** (MariaDB 10.4.32). Apache는 쓰지 않는다.
- PHP 8.2.12 (XAMPP 내장) / **ZipArchive 없음** (그래서 import_lib.php 에 직접 만든 zip 읽기 코드가 있음) / 업로드 최대 40MB
- 웹 서버: `php -S 127.0.0.1:8080` (PHP 내장 서버, **한 번에 요청 하나만 처리** → 오래 걸리는 작업이 있으면 사이트 전체가 멈춤)
- 외부 공개(기본): **Tailscale Funnel 고정 주소** `https://laptop-on15110l.taila34fad.ts.net` → `서버열기_고정주소.bat` (`tailscale funnel --bg 8080`, 재부팅해도 유지). Funnel 이 넘겨주는 Host 는 ts.net 주소 그대로, `X-Forwarded-Proto: https`
- 외부 공개(예비): **ngrok 무료 고정 주소** `https://plop-cloak-degraded.ngrok-free.dev`
  - 처음 방문자에게 ngrok 안내 화면이 한 번 나옴 → Visit Site
  - 한 달 1GB, 2만 요청 한도
- 서버 켜기: XAMPP에서 MySQL Start → `서버열기_ngrok.bat` 더블클릭 → 검은 창 2개(PHP, ngrok)를 닫지 않는다.
- `서버열기.bat`(Cloudflare 임시 주소)은 비상용. 주소가 매번 바뀌어 Spotify 복귀 주소 등록이 매번 필요하다.
- **학교 네트워크(학교 데스크톱)는 ngrok 주소를 차단한다.** 그래서 Tailscale 고정 주소를 만들었다(학교 PC에서 열리는지 발표 전 확인 필요). 그래도 막히면 발표는 서버 노트북에서 `http://127.0.0.1:8080`으로 직접 시연하고, 다른 사람은 휴대폰 데이터로 접속하도록 안내한다. (VPN 등으로 학교 차단을 우회하라고 권하지 않는다)
- 2026-12-03에 MySQL 권한 테이블(mysql/db)이 손상되어 XAMPP 백업으로 복구한 적이 있다. (원본은 `C:\xampp\mysql\corrupt_backup_1203`) 그 뒤로 `db.php`는 설정 계정이 안 되면 root(비밀번호 없음)로 접속한다.

---

## 3. 자동 배포 (GitHub → 노트북)

```
팀원 push → GitHub(evening0728/dashboard, main 브랜치, 공개 저장소)
         → GitHub Actions(.github/workflows/deploy.yml)
         → Tailscale로 노트북(100.x.x.x)에 연결
         → SSH (Windows OpenSSH, 계정 team)
         → deploy.bat 실행: git fetch + git reset --hard origin/main
```
- GitHub Secrets: `TS_AUTHKEY`, `SSH_KEY`, `SERVER_HOST` (값은 문서에 없음)
- 배포 기록: 노트북 `deploy.log`
- **노트북이 꺼져 있을 때 push하면 반영 안 됨** → 노트북을 켠 뒤 `deploy.bat` 더블클릭 또는 Actions에서 Run workflow
- ⚠️ **deploy.bat은 `reset --hard`라서, 노트북에서 직접 고치고 커밋하지 않은 내용은 누군가 push하는 순간 사라진다.** 노트북에서 고쳤으면 바로 commit·push해야 한다. (새로 만든 파일은 남지만, 고친 파일은 되돌아감)
- `.gitignore`: config.php, spotify_config.php, _backup/, tools/, Claude outputs/, _tunnel.log, _diag.txt, _import.php, 서버열기.bat, .vscode/, deploy.log

---

## 4. 파일 구조

| 파일 | 역할 |
|---|---|
| `db.php` | DB 연결. 설정 계정 실패(1045) 시 root로 재시도, DB 없으면(1049) 생성, 필요한 테이블 없으면 setup.php로 보냄, users에 age_group·gender 칸 없으면 자동 추가. `h()`(HTML 이스케이프) 함수 |
| `lib.php` | 분석·추천 함수, 공통 화면 조각: `analyze`, `collab_scores`, `recommend_songs`, `recommend_reason`, `recommend_artist`, `compatibility`, `together_songs`, `share_code`, `song_card`, `song_row`, `chart_row`, `play_all_link`, `upload_card`, `upload_result_card`, `wait_overlay`, `form_token`, `flash`, `is_admin`, `artist_avatar`, `side_nav`, `profile_fields`, `clean_profile`, `friends_schema`, 상수 `AGE_GROUPS`, `GENDERS` |
| `import_lib.php` | 기록 파일 읽기(zip/JSON/HTML/CSV, 스포티파이 기본·확장, 유튜브 테이크아웃, 애플 뮤직, CP949), 곡 찾기(`find_track`), 새 곡 추가(`add_track`, 장르는 같은 가수 곡에서, 모르면 '기타'), 중복 방지 저장(`save_rows`), 외부 장르 조회 함수(MusicBrainz, TheAudioDB) |
| `update_genres.php` | '기타' 가수의 장르를 외부 사이트에서 조회 (`update_unknown_genres($conn, $limit)`, `count_unknown_genre_artists`) |
| `setup.php` | 테이블 7개 생성 + 비었을 때 기본 데이터. 여러 번 열어도 안전. `?reset=1`은 관리자만 |
| `index.php`, `login.php`, `logout.php` | 메인, 로그인·회원가입(연령대·성별 선택 포함), 로그아웃 |
| `result.php` | 분석 결과 화면: 요약 → 취향 저격 아티스트(공유하기) → 추천 플레이리스트 TOP3 → 추천 곡 → 청취 차트 → 또래와 비교 → 기록 초기화 |
| `peers.php` | 또래 비교 계산 (`peer_people`, `peer_avg`, `peer_sentence`, `peer_top_songs`, `peer_chart`, `peer_cmp_rows`) |
| `add.php`, `pick.php` | 기록 추가 화면(곡 고르기, 파일 올리기 안내), 곡 고르기 저장 |
| `upload.php` | 기록 파일 업로드 처리 (fetch로 보내면 JSON 응답). 업로드 한 번에 장르 조회는 5명까지 |
| `play.php` | ▶ 재생 버튼: 청취 기록 1회 추가 후 유튜브로 이동 |
| `charts.php` | 인기 차트: TOP 50(들은 사람 수 순), 장르·최근 30일·실제 사용자만 필터, 급상승 TOP 10 |
| `history.php` | 내 청취 기록: 검색, 출처 필터, 30줄씩 페이지, 한 줄 삭제 |
| `friends.php` | 친구와 비교: 내 링크 복사, 친구 링크 붙여 넣기, 최근 비교한 친구, 내 링크를 본 친구 (※ 사용자가 "해 보고 뺄지 정하자"고 한 기능) |
| `share.php` | 공유 링크 화면(로그인 필요): 공유한 사람의 추천 아티스트 + 나와 일치도. 볼 때 share_views에 기록 |
| `profile.php` | 내 정보: 연령대·성별, 비밀번호 바꾸기(지금 비밀번호 확인, 4자 이상), 화면 테마 버튼 |
| `theme.js` | 라이트·다크 테마. 모든 페이지 `<head>`에서 `style.css` 다음에 불러옴 (result.php는 Chart.js 다음). 선택은 localStorage `theme`('light'/'dark'/'auto'), `<html data-theme="dark">`를 붙임 |
| `songs.php` | 곡 관리(관리자): CSV로 곡 넣기, 곡 정보 고치기, 가수별 장르 정하기, 장르 자동 조회 버튼(20명씩), 중복 곡 합치기, 가수 사진 |
| `demo_users.php` | 가상 사용자 만들기·지우기(관리자), 만들기 전 확인 창 |
| `reclassify_genres.php` | 모든 가수 장르 재조회 (관리자, 10분 가까이 걸리고 사이트가 멈춤 → 메뉴에 넣지 않음) |
| `add_music.php` | 데모용 곡 추가 페이지 (예전 것) |
| `reset.php` | 내 청취 기록 전부 지우기 |
| `spotify*.php`, `spotify_connect.css` | 스포티파이 연결 (개발 모드라 운영자가 등록한 계정만 가능) |
| `style.css` | 전체 디자인 (보라색 계열, 강조는 배경색) |
| `songs_basic.csv` | 기본 곡 500곡 (제목, 가수, 장르, 유튜브 주소) |
| `deploy.bat`, `.github/workflows/deploy.yml`, `setup_ssh.ps1`, `setup_deploy_key.ps1` | 자동 배포 |
| `서버열기_고정주소.bat` / `서버열기_ngrok.bat` / `서버열기.bat` | 서버 켜기 (Tailscale 고정 / ngrok / Cloudflare 임시) |
| `config.example.php`, `spotify_config.example.php` | 설정 예시 (실제 파일은 서버에만) |

---

## 5. DB 구조 (MariaDB, utf8mb4)

| 테이블 | 칸 | 설명 |
|---|---|---|
| `users` | user_id(PK, VARCHAR 20), password(해시), name, is_admin, spotify_refresh, spotify_synced, **age_group**(10대/20대/30대/40대 이상/NULL), **gender**(남/여/NULL) | 사용자. 가상 사용자는 `demo_001` 형식 |
| `tracks` | track_id(PK), title, artist, genre, youtube_url | 모든 사용자가 같이 쓰는 곡 목록 (사용자 구분 없음) |
| `plays` | play_id(PK), user_id, track_id, played_on(DATE), play_count, source_key, UNIQUE(user_id, source_key) | 사용자별 청취 기록 |
| `shares` | code(PK, 8글자), user_id, created_at | 공유 링크 코드 |
| `artists` | name(PK), image | 가수 사진 경로 |
| `genre_lookup_attempts` | artist(PK), status, genre, attempted_at | 장르 자동 조회 기록 (한 번 조회한 가수는 다시 안 함) |
| `share_views` | (viewer_id, owner_id) PK, viewed_at | 누가 누구 공유 링크를 봤는지 |
| `spotify_user_links`, `spotify_user_history` | | 스포티파이 연결 (spotify.php가 만듦) |

`source_key` 규칙: `up:md5(...)` 파일 업로드 / `sp:`, `sptop:` 스포티파이 / `demo:트랙:번호` 가상 사용자 / NULL 곡 고르기(pick.php)·재생 버튼(play.php)

장르: 발라드, 인디, R&B, 힙합, K-POP (기본 5개) + **J-POP**(2026-12-09 추가, 일본 가수 곡 재분류 + 대표곡 추가, 장르 조회에서 j-pop/j-rock/japanese/anime → J-POP) + 자동 조회로 생긴 팝, 일렉트로닉, 록, 재즈, 클래식, 메탈, 컨트리, 레게 + '기타'(모르는 장르)

---

## 6. 핵심 로직

### 6-1. 분석 (`analyze`)
- 사용자의 곡별 재생 수와 **최근 가중치** `GREATEST(0.2, POW(0.5, 지난 날 수/30))` (30일마다 절반, 최소 0.2)
- 결과: total, songs, genres(장르별 재생 수), artists, gw(장르별 가중치), aw(가수별 가중치), tracks

### 6-2. 추천 곡 (`recommend_songs`, 하이브리드)
- 아직 안 들은 곡만 대상으로 한다.
- 취향 점수 = 장르 70% + 가수 30% (가중치 기준). '기타' 장르는 0.3배
- 함께 들은 곡 점수(`collab_scores`, 아이템 협업 필터링): 내가 들은 곡 s를 들은 다른 사람 중 곡 t도 들은 비율
- 섞는 비율 = min(0.45, 0.2 + 0.05 × 나와 겹치는 사람 수)
- 가수당 최대 2곡, 동점은 crc32(uid:tid)로 정렬
- 추천 이유 예: "'X'을(를) 들은 N명 중 M명이 이 곡도 들었어요", "자주 듣는 ○○의 다른 곡이에요"

### 6-3. 플레이리스트 TOP 3
- 많이 들은 장르 순서 ('기타' 제외). **곡이 10곡 미만인 장르는 제외** (`PLAYLIST_MIN_SONGS`)
- 장르별 이름·설명은 result.php의 `$playlistName`, `$playlistDesc`
- 전체 재생 = 유튜브 `watch_videos?video_ids=` (최대 30곡)

### 6-4. 또래 비교 (`peers.php`)
- 사람마다 장르 비율을 먼저 구한 뒤 평균 (한 사람당 같은 무게)
- **5명 미만 그룹은 숨김** (`PEER_MIN`)
- 기본은 가상 사용자 포함, `result.php?peer=real`이면 실제 사용자만

### 6-5. 가상 사용자 (`demo_users.php`)
- 취향 유형 7가지: 발라드파 20%, 힙합R&B파 20%, K-POP파 20%, 인디밴드파 15%, 팝·EDM파 10%, 잡식파 10%, J-POP파 5% (지금 DB에는 기존 120명 + J-POP파 10명(demo_121~130)을 따로 추가해 둠)
- 유형마다 장르별 "인기 순위"를 매기고, 순위 = 곡 수 × (난수)^2.5 로 뽑음 → 인기 곡은 자주, 하위 곡도 가끔
- 좋아하는 가수 2~3명(3~8곡, 4~20회), 5%는 아무 장르, 30~70곡, 최근 1~6개월(최근일수록 많이)
- 연령대·성별은 **유형과 상관없이 고르게** (연령대 각 25%, 남·여 각 45%, 선택 안 함 10%)
- **누를 때마다 다른 결과** (난수 시작값 고정 안 함). 기존 가상 사용자는 지우고 새로 만듦
- 지금 DB에 80명 있음

### 6-6. 장르 자동 조회
- '기타' 가수를 MusicBrainz → TheAudioDB 순으로 조회. 가수 1명에 2초 이상
- 업로드 때 5명, 곡 관리 버튼으로 20명씩

### 6-7. 왼쪽 메뉴 (`side_nav($conn, '키')`)
- 묶음: 내 음악(result, history) / 둘러보기(charts, friends) / 기록 넣기(add, spotify) / 설정(profile) / 관리자(songs, demo)
- 새 페이지를 만들면: `<body class="has-nav">` 다음 줄에 `<?php side_nav($conn, '키'); ?>`, 그리고 lib.php의 `$groups`에 추가
- 화면 폭 800px 이하에서는 위쪽 가로 메뉴로 바뀜

---

## 7. 코딩할 때 주의할 점

- SQL은 **항상 prepared statement**(`prepare` + `bind_param`). 화면 출력은 **항상 `h()`**로 이스케이프
- 데이터를 바꾸는 POST 폼에는 `form_token()`을 넣고 `hash_equals(form_token(), $_POST['token'])`로 확인
- mysqli는 오류 시 예외를 던진다 (PHP 8.1 이상 기본)
- **MariaDB 주의:** ORDER BY에서 별칭끼리 계산(`now_n - before_n`)이 안 된다 → 서브쿼리로 감싸기
- **줄바꿈 주의:** 일부 파일은 CRLF(윈도우식)다 (result.php, upload.php, update_genres.php, import_lib.php, share.php, spotify_connect.php). 고칠 때 원래 줄바꿈을 유지해야 git에서 전체가 바뀐 것으로 보이지 않는다.
- 가상 사용자 조건은 SQL에서 `user_id LIKE 'demo\_%'` (PHP 큰따옴표 문자열 안에서는 `"demo\\_%"`)
- 관리자 확인: `is_admin($conn)` (세션이 아니라 DB를 봄)
- **다크 모드:** 색은 style.css 맨 위 `:root` 변수(--bg, --panel, --fg, --muted, --line, --accent, --rank1~3, --sum, --bad)로 정한다. 새 CSS에 색을 직접 쓰면(#fff 등) 맨 아래 `html[data-theme="dark"]` 묶음에도 다크용 색을 추가해야 한다. 새 페이지를 만들면 `<head>`에 `<script src="theme.js"></script>`를 넣는다.
- 오래 걸리는 작업은 php -S가 멈추므로 나눠서 처리 (예: 장르 조회 5명/20명씩)
- **ngrok으로 들어온 요청도 REMOTE_ADDR이 127.0.0.1로 보인다.** "이 컴퓨터에서만" 쓰는 임시 스크립트는 `X-Forwarded-For` 헤더가 없을 때만 실행되게 해야 한다. 임시 스크립트는 `_backup/` 안에 두고, 다 쓰면 내용을 `<?php exit;`로 바꿔 둔다.

---

## 8. 지금 상태 (2026-12-03 오전 기준, GitHub 커밋 b1fffa4 이후)

완료:
- 여러 플랫폼 기록 업로드, 곡 고르기, 업로드 결과 카드, 대기 화면
- 하이브리드 추천, 플레이리스트, 공유(PNG·링크), 친구와 일치도
- 곡 1,037곡 (기본 500곡 + 업로드로 추가된 곡), 유튜브 주소 없는 곡 13곡만 남음 (그중 3곡은 예시 CSV가 잘못 들어간 "Song Title" 같은 쓰레기 데이터 → 곡 관리에서 정리 필요)
- 장르 자동 조회 (팀원 kangms12 작업) + 업로드 시 5명 제한
- 왼쪽 메뉴(묶음), 내 분석 바로가기, 인기 차트, 내 청취 기록, 친구와 비교, 내 정보(연령대·성별·비밀번호·다크 모드), 또래 비교, 가상 사용자 80명
- ngrok 고정 주소, 자동 배포

- 내 정보: 비밀번호 바꾸기, 다크 모드(theme.js)
- 스포티파이 복귀 주소: Spotify 대시보드 'My Spotify App'에 `https://laptop-on15110l.taila34fad.ts.net/spotify_callback.php`, ngrok 주소, `http://127.0.0.1:8080/spotify_callback.php` 등록 완료(2026-12-10, 새 개발자 약관 동의함). 서버 `spotify_config.php`의 `$SPOTIFY_REDIRECT_URIS`에도 셋 다 있음. 개발 모드 허용 사용자 3/5명 (박준열, 권아영, 김민성)
- 12-03 작업분은 모두 GitHub에 push 완료 (8754b61, b1fffa4)

남은 일 (사용자가 직접 해야 하는 것):
1. **스포티파이 Client Secret 교체**: 팀원 커밋으로 실제 Secret이 공개 저장소 기록에 남아 있다 → Spotify 대시보드에서 Rotate 후 서버 `spotify_config.php`(와 팀원 컴퓨터 설정) 갱신. (example 파일은 이미 빈칸으로 되돌림)
2. (완료) 스포티파이 Redirect URI 등록. spotify.php가 `$SPOTIFY_REDIRECT_URIS` 중 지금 접속 주소에 맞는 것을 자동 선택
3. 친구와 비교 페이지를 남길지 결정
4. 실제 사용자 모으기 (과 친구들에게 가입 → 연령대·성별 선택 → 곡 5곡 이상 고르기)
5. 발표 전: 가상 사용자는 다시 만들지 말 것 (누를 때마다 추천 결과가 바뀜), 노트북 절전 끄고 전원 연결

이후 아이디어 (아직 안 함):
- 나의 음악 리포트 (스포티파이 연말 결산 같은 카드)
- 구글 설문 CSV → 사용자로 넣기
- '기타' 장르 남은 곡 정리

---

## 9. 체험 계정

- minseong (이름 '민성', 관리자), jiwoo, ayoung, newbie(기록 없음) 등. 비밀번호는 문서에 적지 않는다. (setup.php가 만든 체험 계정은 README에 있음)
- admin 계정: 비밀번호는 서버 `config.php`의 관리자 비밀번호
