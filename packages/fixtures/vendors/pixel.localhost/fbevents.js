// Fake Meta pixel: a first-party cookie and a tracking hit.
document.cookie = "_fbp=fb.1.fixture; path=/; max-age=7776000; samesite=lax";
new Image().src = "http://pixel.localhost/tr?ev=PageView";
