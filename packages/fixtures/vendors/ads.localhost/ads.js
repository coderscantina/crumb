// Fake Google Ad Manager tag: a first-party cookie and an ad request.
document.cookie = "__gads=ID=fixture; path=/; max-age=33696000; samesite=lax";
new Image().src = "http://ads.localhost/ad?slot=top";
