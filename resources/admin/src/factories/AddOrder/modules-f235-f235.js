  // Baseline module f235 in js/AddOrder~31ecd969.a4d2b92c.js:1:41243
  "0:f235": function (e, t, r) {
  "use strict";

  r.d(t, "h", function () {
    return n;
  }), r.d(t, "a", function () {
    return a;
  }), r.d(t, "g", function () {
    return i;
  }), r.d(t, "b", function () {
    return s;
  }), r.d(t, "f", function () {
    return c;
  }), r.d(t, "c", function () {
    return l;
  }), r.d(t, "d", function () {
    return u;
  }), r.d(t, "e", function () {
    return d;
  });
  var o = r("a27e");
  function n(e) {
    return Object(o["a"])({
      url: "list_promo_code",
      params: e
    });
  }
  function a() {
    return Object(o["a"])({
      url: "add_promo_code/page"
    });
  }
  function i() {
    return Object(o["a"])({
      url: "auto_promo_code"
    });
  }
  function s(e) {
    return Object(o["a"])({
      url: "add_promo_code",
      method: "post",
      data: e
    });
  }
  function c(e) {
    return Object(o["a"])({
      url: "expired_promo_code",
      method: "post",
      data: {
        id: e
      }
    });
  }
  function l(e) {
    return Object(o["a"])({
      url: "delete_promo_code",
      method: "post",
      data: {
        id: e
      }
    });
  }
  function u(e) {
    return Object(o["a"])({
      url: "save_promo_code/page",
      params: {
        id: e
      }
    });
  }
  function d(e) {
    return Object(o["a"])({
      url: "save_promo_code",
      method: "post",
      data: e
    });
  }
},
