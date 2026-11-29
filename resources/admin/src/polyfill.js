// Baseline module db4d in js/vendors~index~5d5f8003.0edd28d4.js:1:81277
export default function (module, exports, requireModule) {
  "use strict";

  (function (t) {
    if (requireModule("6b90"), requireModule("f3a2"), requireModule("76de"), t._babelPolyfill) throw new Error("only one instance of babel-polyfill is allowed");
    t._babelPolyfill = !0;
    var n = "defineProperty";
    function r(t, e, r) {
      t[e] || Object[n](t, e, {
        writable: !0,
        configurable: !0,
        value: r
      });
    }
    r(String.prototype, "padLeft", "".padStart), r(String.prototype, "padRight", "".padEnd), "pop,reverse,shift,keys,values,entries,indexOf,every,some,forEach,map,filter,find,findIndex,includes,join,slice,concat,push,splice,unshift,sort,lastIndexOf,reduce,reduceRight,copyWithin,fill".split(",").forEach(function (t) {
      [][t] && r(Array, t, Function.call.bind([][t]));
    });
  }).call(this, requireModule("c8ba"));
}
