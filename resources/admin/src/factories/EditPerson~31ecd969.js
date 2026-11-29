export default {
  // Baseline module 2532 in js/EditPerson~31ecd969.cb5f7a14.js:1:89
  "0:2532": function (e, a, t) {
  "use strict";

  var r = t("23e7"),
    s = t("5a34"),
    n = t("1d80"),
    i = t("ab13");
  r({
    target: "String",
    proto: !0,
    forced: !i("includes")
  }, {
    includes: function (e) {
      return !!~String(n(this)).indexOf(s(e), arguments.length > 1 ? arguments[1] : void 0);
    }
  });
},
  // Baseline module 5a34 in js/EditPerson~31ecd969.cb5f7a14.js:1:332
  "0:5a34": function (e, a, t) {
  var r = t("44e7");
  e.exports = function (e) {
    if (r(e)) throw TypeError("The method doesn't accept regular expressions");
    return e;
  };
},
  // Baseline module ab13 in js/EditPerson~31ecd969.cb5f7a14.js:1:7264
  "0:ab13": function (e, a, t) {
  var r = t("b622"),
    s = r("match");
  e.exports = function (e) {
    var a = /./;
    try {
      "/./"[e](a);
    } catch (t) {
      try {
        return a[s] = !1, "/./"[e](a);
      } catch (r) {}
    }
    return !1;
  };
},
  // Baseline module caad in js/EditPerson~31ecd969.cb5f7a14.js:1:10649
  "0:caad": function (e, a, t) {
  "use strict";

  var r = t("23e7"),
    s = t("4d64").includes,
    n = t("44d2"),
    i = t("ae40"),
    o = i("indexOf", {
      ACCESSORS: !0,
      1: 0
    });
  r({
    target: "Array",
    proto: !0,
    forced: !o
  }, {
    includes: function (e) {
      return s(this, e, arguments.length > 1 ? arguments[1] : void 0);
    }
  }), n("includes");
},
}
