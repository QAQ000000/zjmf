export default {
  // Baseline module 90ba in js/EmailLogDetail1~f71cff67.89f1aef1.js:1:1278
  "0:90ba": function (e, t, r) {
  "use strict";

  r.d(t, "k", function () {
    return a;
  }), r.d(t, "a", function () {
    return i;
  }), r.d(t, "i", function () {
    return u;
  }), r.d(t, "g", function () {
    return l;
  }), r.d(t, "f", function () {
    return o;
  }), r.d(t, "j", function () {
    return c;
  }), r.d(t, "h", function () {
    return s;
  }), r.d(t, "b", function () {
    return d;
  }), r.d(t, "d", function () {
    return m;
  }), r.d(t, "c", function () {
    return f;
  }), r.d(t, "e", function () {
    return g;
  });
  var n = r("a27e");
  function a(e) {
    return Object(n["a"])({
      url: "log_record/systemlog",
      params: e
    });
  }
  function i(e) {
    return Object(n["a"])({
      url: "log_record/adminlog",
      params: e
    });
  }
  function u(e) {
    return Object(n["a"])({
      url: "log_record/notifylog",
      params: e
    });
  }
  function l(e) {
    return Object(n["a"])({
      url: "log_record/emaillog",
      params: e
    });
  }
  function o(e) {
    return Object(n["a"])({
      url: "log_record/emaildetail/" + e
    });
  }
  function c(e) {
    return Object(n["a"])({
      url: "log_record/smslog",
      params: e
    });
  }
  function s(e) {
    return Object(n["a"])({
      url: "log_record/cronsystemlog",
      params: e
    });
  }
  function d(e) {
    return Object(n["a"])({
      url: "log_record/api_log",
      params: e
    });
  }
  function m(e) {
    return Object(n["a"])({
      url: "log_record/delete_log_page",
      params: e
    });
  }
  function f(e) {
    return Object(n["a"])({
      url: "log_record/affirm_delete_log_page",
      params: e
    });
  }
  function g(e) {
    return Object(n["a"])({
      url: "log_record/delete_log",
      method: "delete",
      params: e
    });
  }
},
}
