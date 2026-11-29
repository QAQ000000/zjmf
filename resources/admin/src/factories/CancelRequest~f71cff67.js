export default {
  // Baseline module c2b8 in js/CancelRequest~f71cff67.296c77ab.js:1:4058
  "0:c2b8": function (e, t, a) {
  "use strict";

  a.d(t, "e", function () {
    return r;
  }), a.d(t, "d", function () {
    return l;
  }), a.d(t, "b", function () {
    return s;
  }), a.d(t, "a", function () {
    return c;
  }), a.d(t, "c", function () {
    return u;
  });
  var n = a("a27e");
  function r() {
    return Object(n["a"])({
      url: "cancel_request/list"
    });
  }
  function l() {
    return Object(n["a"])({
      url: "cancel_request/cancellist"
    });
  }
  function s(e) {
    return Object(n["a"])({
      url: "cancel_request/list",
      method: "delete",
      params: {
        id: e
      }
    });
  }
  function c() {
    return Object(n["a"])({
      url: "request_cancel_reason"
    });
  }
  function u(e) {
    return Object(n["a"])({
      url: "request_cancel_reason_post",
      method: "post",
      data: e
    });
  }
},
}
