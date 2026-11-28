// Fake chat widget that no config lists: a cookie and both storage types.
document.cookie = "chat_uid=fixture; path=/; max-age=31536000; samesite=lax";
localStorage.setItem("chat:visitor", "fixture");
sessionStorage.setItem("chat:open", "0");
