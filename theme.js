// 화면 테마 (라이트 / 다크): 페이지의 <head> 에서 가장 먼저 실행해서, 화면이 하얗게 번쩍이지 않게 합니다.
//   - 고른 값은 이 브라우저(localStorage 'theme')에 저장: 'light', 'dark', 'auto'(컴퓨터·휴대폰 설정 따름)
//   - <html data-theme="dark"> 가 붙으면 style.css 의 다크 색이 적용됩니다.
//   - 차트(Chart.js)가 먼저 불러와져 있으면 글자·선 색도 어둡게 맞춥니다. (result.php 는 Chart.js 다음에 이 파일을 불러옴)
(function () {
  var saved = 'auto';
  try { saved = localStorage.getItem('theme') || 'auto'; } catch (e) {}

  function isDark(choice) {
    return choice === 'dark' ||
           (choice === 'auto' && window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches);
  }
  function apply(choice) {
    var dark = isDark(choice);
    document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
    if (window.Chart) {
      Chart.defaults.color = dark ? '#c9c4dc' : '#666';
      Chart.defaults.borderColor = dark ? 'rgba(255,255,255,.12)' : 'rgba(0,0,0,.1)';
      // 원형 차트 조각 사이의 선 (기본은 흰색이라 다크 모드에서 눈에 띔)
      Chart.defaults.elements.arc.borderColor = dark ? '#1e1b2b' : '#fff';
    }
  }
  apply(saved);

  // 내 정보 화면의 테마 버튼에서 사용: 저장하고 바로 적용
  window.setTheme = function (choice) {
    try { localStorage.setItem('theme', choice); } catch (e) {}
    saved = choice;
    apply(choice);
  };
  window.getTheme = function () { return saved; };
})();
