// Fake Google Analytics 4: first-party cookies and a collect hit.
document.cookie = "_ga=GA1.1.fixture; path=/; max-age=63072000; samesite=lax";
document.cookie = "_ga_FIXTURE=GS1.1.fixture; path=/; max-age=63072000; samesite=lax";
new Image().src = "http://tags.localhost/collect?v=2";
