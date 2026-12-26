(function () {
  'use strict';
  var deferredPrompt;
  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault(); deferredPrompt = event;
    var button = document.getElementById('installApp');
    if (button) button.style.display = 'inline-block';
  });
  var installButton = document.getElementById('installApp');
  if (installButton) installButton.addEventListener('click', async function () {
    if (deferredPrompt) {
      deferredPrompt.prompt();
      var choice = await deferredPrompt.userChoice;
      deferredPrompt = null;
      if (choice.outcome === 'accepted') installButton.textContent = 'برنامه نصب شد';
    } else {
      alert('برای نصب، از منوی مرورگر گزینه Add to Home Screen / Install app را انتخاب کنید.');
    }
  });
  if ('serviceWorker' in navigator && location.protocol !== 'file:') {
    window.addEventListener('load', function () { navigator.serviceWorker.register('sw.js').catch(function () {}); });
  }
})();
