# 🎵 음악 추천 대시보드 (팀 공사공오)

청취 기록을 넣으면 많이 들은 장르와 가수를 분석해서, 취향에 맞는 곡·플레이리스트·아티스트를 추천해 주는 웹사이트입니다.
PHP + MySQL(XAMPP)로 만들었고, 팀장 노트북이 공개 서버 역할을 합니다.

**사이트 주소: https://laptop-on15110l.taila34fad.ts.net** (Tailscale 고정 주소, 서버를 다시 켜도 그대로)
예비 주소: https://plop-cloak-degraded.ngrok-free.dev (ngrok, 학교 인터넷에서는 막힘 / 처음에 **Visit Site** 클릭)

---

## 1. 팀원 작업 방법 (가장 중요)

> **모든 수정은 GitHub을 통해서만 합니다.**
> `main` 브랜치에 push 하면 약 30초 뒤 공개 서버(팀장 노트북)에 **자동으로 반영**됩니다.
> 서버 노트북에서 파일을 직접 고치면 다음 배포 때 GitHub 내용으로 **덮어써집니다.**

### 처음 한 번
1. 팀장에게 GitHub 아이디를 알려 주고, 초대 메일에서 **수락**합니다. (수락해야 push 가능)
2. Git 설치: `winget install --id Git.Git -e` (설치 후 터미널을 다시 열기)
3. 이름·이메일 등록
   ```
   git config --global user.name "내 GitHub 아이디"
   git config --global user.email "내 GitHub 이메일"
   ```
4. 코드 받기 (내 컴퓨터 XAMPP에서 시험하려면 `C:\xampp\htdocs` 안에서 받기)
   ```
   cd C:\xampp\htdocs
   git clone https://github.com/evening0728/dashboard.git
   ```
5. `config.example.php` 를 복사해서 이름을 `config.php` 로 바꿉니다. (스포티파이를 쓰려면 `spotify_config.example.php` → `spotify_config.php` 도)
6. XAMPP 에서 Apache, MySQL 을 켜고 `http://localhost/dashboard/setup.php` 를 한 번 엽니다. → 내 컴퓨터에 DB와 곡 데이터가 만들어집니다.
7. 곡 500개를 모두 넣으려면 `admin / admin1234` 로 로그인 → **곡 관리** → `songs_basic.csv` 를 올립니다. (이미 있는 곡은 건너뜀)

### 코드를 고칠 때마다
```
git pull                              ← 다른 팀원이 올린 최신 코드 먼저 받기
(코드 수정하고 내 컴퓨터에서 확인)
git add .
git commit -m "무엇을 고쳤는지 짧게"   ← 예: "결과 화면 글자 크기 수정"
git push                              ← 올리면 공개 서버에 자동 반영
```

### 지켜 주세요
- **`config.php`, `spotify_config.php` 는 절대 올리지 않습니다.** (비밀번호가 들어 있음. `.gitignore` 로 막아 두었음)
- 같은 파일을 여러 명이 동시에 고치면 충돌이 납니다. **파일별로 담당을 나누고**, 고치기 전에 꼭 `git pull` 하기.
- push 했는데 사이트에 반영이 안 되면 → 저장소의 **Actions** 탭에서 ✅/❌ 확인. ❌ 이면 팀장에게 알려 주세요.

### 충돌(CONFLICT)이 났을 때
`git pull` 했을 때 `CONFLICT` 가 나오면, 해당 파일을 열어 아래 표시를 찾아 남길 내용만 남기고 표시 줄은 지웁니다.
```
<<<<<<< HEAD
내가 고친 내용
=======
다른 팀원이 고친 내용
>>>>>>> 
```
그다음 `git add .` → `git commit -m "충돌 정리"` → `git push`

---

## 2. 자동 배포 구조

```
팀원 A / B / C ──push──▶ GitHub (main)
                            │
                            ▼
                     GitHub Actions  (.github/workflows/deploy.yml)
                            │  ① Tailscale 로 노트북에 연결
                            │  ② SSH 로 team 계정 접속
                            ▼
                     팀장 노트북 (Windows, OpenSSH Server)
                            │  ③ deploy.bat 실행 → git fetch + reset
                            ▼
              C:\xampp\htdocs\music-dashboard  →  공개 사이트에 바로 반영
```

| 구간 | 방식 |
|---|---|
| 팀원 → GitHub | HTTPS (브라우저 로그인) |
| GitHub Actions → 노트북 | SSH (키 인증) + Tailscale (노트북이 공유기 안에 있어서 필요) |
| 노트북 → htdocs | `deploy.bat` (git 으로 최신 코드 받기, 배포 기록은 `deploy.log`) |

GitHub Secrets (Settings → Secrets and variables → Actions)

| 이름 | 내용 |
|---|---|
| `SSH_KEY` | 노트북 team 계정 접속용 개인키 (`setup_deploy_key.ps1` 이 만듦) |
| `SERVER_HOST` | 노트북의 Tailscale 주소 (100.x.x.x) |
| `TS_AUTHKEY` | Tailscale auth key (Reusable + Ephemeral, **90일마다 새로 만들어야 함**) |

---

## 3. 서버 노트북 관리 (팀장용)

### 사이트 켜기
1. XAMPP 제어판에서 **MySQL Start** (Apache 는 켜지 않아도 됩니다)
2. `서버열기_고정주소.bat` 더블클릭 → PHP 서버 창이 뜹니다. **닫지 마세요.**
3. 공개 주소는 항상 **https://laptop-on15110l.taila34fad.ts.net** 입니다. (Tailscale Funnel, 노트북을 다시 켜도 자동으로 유지)

   | 파일 | 주소 | 비고 |
   |---|---|---|
   | `서버열기_고정주소.bat` | https://laptop-on15110l.taila34fad.ts.net | 기본. Spotify 연결 가능 |
   | `서버열기_ngrok.bat` | https://plop-cloak-degraded.ngrok-free.dev | 학교 인터넷에서 막힘. Spotify 연결 가능 |
   | `서버열기.bat` | 켤 때마다 바뀌는 ○○○.trycloudflare.com | 비상용. Spotify 는 주소를 매번 등록해야 함 |
4. 검은 창을 닫거나 노트북이 꺼지거나 절전되면 사이트도 꺼집니다. 발표 날에는 전원을 꽂고 절전을 꺼 두세요.

> 다른 노트북에서 처음 켤 때는 ngrok 계정 인증이 필요합니다: dashboard.ngrok.com → **Your Authtoken** 의 복사 버튼 →
> PowerShell 에서 `ngrok config add-authtoken (복사한 토큰)` 한 번 실행. (토큰은 비밀번호와 같으니 공유 금지)
> 고정 주소를 끄려면: 명령 프롬프트에서 `tailscale funnel --https=443 off`

### 처음 설치할 때 (이미 완료)
| 순서 | 할 일 |
|---|---|
| 1 | 관리자 PowerShell: `powershell -ExecutionPolicy Bypass -File C:\xampp\htdocs\music-dashboard\setup_ssh.ps1` (OpenSSH 서버, 방화벽, team 계정) |
| 2 | Tailscale 설치·로그인 → 노트북 주소 100.x.x.x 확인 |
| 3 | 관리자 PowerShell: `...\setup_deploy_key.ps1` → 개인키를 GitHub Secret `SSH_KEY` 에 등록 |
| 4 | Git 설치(`winget install --id Git.Git -e --scope machine`), `Restart-Service sshd` |
| 5 | 이 폴더에서 `git init -b main` → 첫 push |

### 배포가 실패할 때
| 증상 | 해결 |
|---|---|
| Tailscale 단계 ❌ | `TS_AUTHKEY` 만료 → Tailscale 관리 화면에서 키 새로 만들어 Secret 교체 |
| SSH 단계 timed out | 노트북이 꺼짐/절전/Tailscale 꺼짐 → 켠 뒤 Actions 에서 **Run workflow** |
| SSH Permission denied | `SSH_KEY` 가 잘못됨 → `setup_deploy_key.ps1` 다시 실행 후 Secret 교체 |
| `git` 을 찾을 수 없음 | 노트북에 Git 설치 후 관리자 PowerShell 에서 `Restart-Service sshd` |
| deploy.bat 에서 fetch 실패 | 저장소가 Private 이면 노트북이 코드를 못 받음 → Public 으로 두기 |
| 노트북이 꺼져 있을 때 push 해서 반영 안 됨 | 노트북을 켠 뒤 `deploy.bat` 더블클릭 (또는 Actions 에서 **Run workflow**) |
| 업로드할 때 오류 (`genre_lookup_attempts` 없음) | 브라우저로 `setup.php` 한 번 열기 (없는 테이블만 만들고 기존 데이터는 그대로) |

---

## 4. 사이트 기능

| 기능 | 설명 |
|---|---|
| 좋아하는 곡 고르기 | 가입 직후 곡을 검색해서 고르면 바로 분석 (파일 없이 시작) |
| 기록 파일 올리기 | 유튜브(구글 테이크아웃 zip/JSON/HTML), 스포티파이 데이터, 애플 뮤직 CSV, 엑셀 CSV — 종류 자동 인식, 같은 기록은 두 번 안 셈 |
| 처음 보는 곡 자동 추가 | 장르는 같은 가수의 곡을 보고 정하고, 모르면 '기타' |
| 곡·가수 사진 | 곡 사진은 그 곡 유튜브 영상의 미리보기 사진(누르면 유튜브), 가수 사진은 스포티파이 공식 사진(스포티파이 아이콘과 함께, 누르면 스포티파이 가수 페이지). 사진 파일은 저장하지 않고 주소로만 불러옴. 곡 관리에서 직접 올린 가수 사진이 있으면 그것이 우선 |
| 유튜브 주소 자동 연결 | 새로 추가된 곡은 유튜브에서 "가수 + 제목"으로 찾아 첫 번째 영상 주소를 넣음. 업로드·스포티파이 때 10곡, 곡 관리 CSV 때 20곡까지, 나머지는 재생 버튼을 누를 때 그 곡만 바로 연결 |
| 장르 자동 조회 | '기타' 가수의 장르를 MusicBrainz·TheAudioDB 에서 찾음. 업로드 때 5명씩, 나머지는 곡 관리의 **장르 자동 조회** 버튼(20명씩) |
| 왼쪽 메뉴 | 묶음별: 내 음악(내 분석+바로가기, 내 청취 기록) · 둘러보기(인기 차트, 친구와 비교) · 기록 넣기(기록 추가, 스포티파이) · 설정(내 정보) · 관리자(곡 관리, 가상 사용자). 휴대폰에서는 위쪽 가로 메뉴 |
| 인기 차트 | 전체 사용자 기준 TOP 50(들은 사람 수 순), 장르별·최근 30일·실제 사용자만 필터, 급상승 TOP 10, 전체 재생 |
| 내 청취 기록 | 내 기록 목록, 제목·가수 검색, 출처(업로드·스포티파이·곡 고르기) 필터, 30줄씩 페이지, 한 줄 지우기 |
| 내 정보 | 연령대·성별, **비밀번호 바꾸기**(지금 비밀번호 확인 후), **화면 테마**(라이트·다크·기기 설정 따름, 브라우저에 저장) |
| 친구와 비교 | 내 공유 링크 복사, 친구 링크 붙여 넣어 비교, 최근 비교한 친구·내 링크를 본 친구(일치도 %) |
| 하이브리드 추천 | ① 취향(장르 70%·가수 30%, 최근 기록일수록 크게) ② 함께 들은 곡(협업 필터링) ③ 가수당 최대 2곡 ④ 곡마다 추천 이유 |
| 추천 플레이리스트 TOP 3 | 많이 들은 장르별 30곡, 유튜브 전체 재생 (곡이 10곡 미만인 장르는 제외) |
| 공유 | 결과 화면의 **취향 저격 아티스트** 카드 → 공유하기 → PNG·링크로 공유, 친구와 취향 비교 |
| 스포티파이 연결 | 개발 모드라 운영자가 등록한 5명까지만 가능. **자동 가져오기**: 서버 노트북의 작업 스케줄러가 30분마다 연결된 사용자의 최근 50곡을 가져와서 Last.fm 처럼 기록이 계속 쌓임 (노트북이 켜져 있을 때만) |
| 또래 비교 | 가입·내 정보에서 연령대·성별(선택) → 결과 화면에서 같은 연령대·성별 평균과 장르 비교, 연령대별·성별 장르 차트, 또래 인기 곡. 5명 미만 그룹은 숨김, 실제 사용자만/가상 포함 전환 |
| 가상 사용자 (관리자) | 취향 유형 6가지로 가상 사용자 40·80·120명 생성 (연령대·성별은 유형과 상관없이 고르게) → "함께 들은 곡" 추천이 작동하도록. 아이디 `demo_001` 형식, 로그인 불가, 버튼 하나로 전부 삭제 |
| 곡 관리 (관리자) | CSV 로 곡 추가, 장르·제목·가수·유튜브 주소 고치기, 중복 곡 합치기, 가수 사진 |

곡 데이터: 기본 곡 `songs_basic.csv` (K-POP·발라드·인디·R&B·힙합 500곡 + J-POP)
체험 계정: minseong / 1234, jiwoo / 1234, newbie / 1234 (기록 없음)

---

## 5. 파일 설명

| 파일 | 역할 |
|---|---|
| `config.example.php` | 설정 예시 → 복사해서 `config.php` 로 (DB 접속, 관리자 비밀번호) |
| `db.php` | DB 연결 |
| `lib.php` | 분석·추천 함수, 업로드 결과 카드, 대기 화면 |
| `import_lib.php` | 여러 플랫폼 기록 파일 읽기, 곡 찾기·자동 추가, 중복 방지 저장 |
| `setup.php` | 테이블 7개 생성 + 기본 데이터 (여러 번 열어도 안전) |
| `index.php` / `login.php` / `logout.php` | 메인, 로그인·회원가입, 로그아웃 |
| `add.php` / `pick.php` | 청취 기록 추가 화면, 좋아하는 곡 고르기 저장 |
| `upload.php` | 기록 파일 올리기 |
| `update_genres.php` | '기타' 가수 장르 자동 조회 (업로드·곡 관리에서 사용) |
| `spotify_auto_sync.php` | 스포티파이 자동 가져오기 (명령 창 전용, 작업 스케줄러가 30분마다 실행. 켜기·끄기는 노트북 `_backup\autosync_on.bat` / `autosync_off.bat`) |
| `artist_photos.php` | 가수 사진 찾기: 스포티파이에서 가수 이름을 검색해 공식 사진 주소와 가수 페이지 주소를 `artist_spotify` 표에 저장 (자동 가져오기가 30분마다 새 가수 40명씩) |
| `youtube_lookup.php` | 유튜브 주소가 없는 곡에 유튜브 검색 첫 영상 주소 자동 연결 (업로드·스포티파이·곡 관리·재생 버튼에서 사용) |
| `reclassify_genres.php` | 모든 가수 장르 다시 조회 (관리자, 10분 가까이 걸리고 사이트가 멈춤 → 주의) |
| `result.php` | 분석 결과 화면 |
| `share.php` | 공유 링크 화면 (취향 비교) |
| `play.php` | 재생 버튼 → 기록 1회 추가 후 유튜브 이동 |
| `songs.php` / `add_music.php` | 곡 관리 (관리자) |
| `charts.php` | 인기 차트 |
| `history.php` | 내 청취 기록 (검색·페이지·한 줄 삭제) |
| `friends.php` | 친구와 비교 (share_views 테이블) |
| `profile.php` | 내 정보 (연령대·성별, 비밀번호 바꾸기, 화면 테마) |
| `theme.js` | 라이트·다크 테마 적용 (모든 페이지 head 에서 불러옴, localStorage 'theme') |
| `peers.php` | 또래 비교 계산 (그룹 평균 장르 비율, 또래 인기 곡) |
| `demo_users.php` | 가상 사용자 만들기·지우기 (관리자, 협업 필터링 확인용) |
| `reset.php` | 내 청취 기록 지우기 |
| `spotify*.php` | 스포티파이 연결 |
| `style.css` | 화면 디자인 |
| `songs_basic.csv` | 기본 곡 (500곡 + J-POP, 제목·가수·장르·유튜브 주소) |
| `docs/AI_HANDOFF.md` | 다른 AI(ChatGPT 등)에게 붙여 넣으면 이 프로젝트를 이어서 작업할 수 있는 인수인계 문서 |
| `서버열기_고정주소.bat` | 서버 켜기 (PHP 서버 + Tailscale 고정 주소) |
| `서버열기_ngrok.bat` | 서버 켜기 (PHP 서버 + ngrok 주소) |
| `서버열기.bat` | 서버 켜기 (PHP 서버 + Cloudflare 임시 주소) |
| `deploy.bat` | 서버 배포 스크립트 (GitHub Actions 가 실행) |
| `.github/workflows/deploy.yml` | 자동 배포 설정 |
| `setup_ssh.ps1` / `setup_deploy_key.ps1` | 서버 노트북 SSH·배포 키 설정 (처음 한 번) |
