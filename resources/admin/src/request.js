// Baseline module a27e in js/app~5a11b65b.94a330a1.js:1:90640
export default function (module, exports, requireModule) {
  "use strict";

  requireModule("4160"), requireModule("c975"), requireModule("a15b"), requireModule("b0c0"), requireModule("d3b7"), requireModule("ac1f"), requireModule("25f0"), requireModule("5319"), requireModule("1276"), requireModule("159b");
  var c = requireModule("53ca"),
    o = (requireModule("96cf"), requireModule("1da1")),
    apiBaseModule = requireModule("dee4"),
    routerModule = requireModule("a18c"),
    r = requireModule("bc3a"),
    f = requireModule.n(r),
    ElementUI = requireModule("5c96"),
    storeModule = requireModule("4360"),
    s = requireModule("fa7d"),
    client = (requireModule("4328"), f.a.create({
      baseURL: apiBaseModule["a"],
      timeout: 6e6,
      xsrfCookieName: "XSRF-TOKEN",
      xsrfHeaderName: "X-XSRF-TOKEN"
    }));
  client.defaults.withCredentials = !0;
  var m = function (e) {
      var t = arguments.length > 1 && void 0 !== arguments[1] && arguments[1],
        n = e.url;
      return t && (n = e.baseURL + e.url.substring(1, e.url.length)), "get" === e.method ? encodeURIComponent(n + JSON.stringify(e.params)) : encodeURIComponent(e.url + JSON.stringify(e.data));
    },
    pendingRequests = {},
    g = f.a.CancelToken,
    b = function (e) {
      var t = arguments.length > 1 && void 0 !== arguments[1] && arguments[1];
      pendingRequests[e] && t && pendingRequests[e]("取消重复请求"), delete pendingRequests[e];
    },
    h = function () {
      var e = Object(o["a"])(regeneratorRuntime.mark(function e(t) {
        var n, o, d, a, r, f, i, u;
        return regeneratorRuntime.wrap(function (e) {
          while (1) switch (e.prev = e.next) {
            case 0:
              if (!(t.data instanceof FormData) && !Object(s["d"])(t.data)) if ("object" === Object(c["a"])(t.data) || -1 == t.data.indexOf("&")) {
                for (d in n = JSON.stringify(t.data), o = JSON.parse(n), o) Object(s["d"])(o[d]) || 13 === o[d].toString().length && o[d] % 1e3 === 0 && (o[d] /= 1e3);
                t.data = o;
              } else a = t.data.split("&"), r = "", a.forEach(function (e) {
                if (-1 != e.indexOf("=")) {
                  var t = e.split("=");
                  13 === t[1].toString().length && parseInt(t[1]) % 1e3 === 0 && (t[1] /= 1e3), r += t.join("=") + "&";
                }
              }), t.data = r.substr(0, r.length - 1);
              if (!Object(s["d"])(t.params)) {
                for (u in f = JSON.stringify(t.params), i = JSON.parse(f), i) Object(s["d"])(i[u]) || 13 === i[u].toString().length && i[u] % 1e3 === 0 && (i[u] /= 1e3);
                t.params = i;
              }
            case 2:
            case "end":
              return e.stop();
          }
        }, e);
      }));
      return function (t) {
        return e.apply(this, arguments);
      };
    }();
  client.interceptors.request.use(function () {
    var e = Object(o["a"])(regeneratorRuntime.mark(function e(t) {
      var n;
      return regeneratorRuntime.wrap(function (e) {
        while (1) switch (e.prev = e.next) {
          case 0:
            const requestBase = new URL(t.baseURL || ".", document.baseURI);
            const requestUrl = new URL(t.url, requestBase);
            if (requestUrl.origin !== window.location.origin) {
              t.withCredentials = false;
              t.xsrfCookieName = null;
            }
            const allowParallelOrderRead = t.method === "get" && (
              /\/orders\/set_config\/?$/.test(requestUrl.pathname) || (
                /\/order\/create_page\/?$/.test(requestUrl.pathname)
                && [1, "1"].includes(t.params?.flag ?? requestUrl.searchParams.get("flag"))
              )
            );
            const allowParallel = allowParallelOrderRead
              || /\/(?:zjmf_finance_api\/upstreamhost|options\/edit_config\/[^/]+)\/?$/.test(requestUrl.pathname);
            return n = m(t, !0), !allowParallel && b(n, !0), t.cancelToken = new g(function (e) {
              pendingRequests[n] = e, storeModule["a"].commit("pushToken", {
                cancelToken: e
              }), window.cancel = e;
            }), t.params ? (localStorage.getItem("lang_first"), t.params.request_time = new Date().getTime(), t.params.languagesys = localStorage.getItem("zjmf_lang_type")) : (localStorage.getItem("lang_first"), t.params = {
              request_time: new Date().getTime(),
              languagesys: localStorage.getItem("zjmf_lang_type")
            }), e.next = 6, h(t);
          case 6:
            return e.abrupt("return", t);
          case 7:
          case "end":
            return e.stop();
        }
      }, e);
    }));
    return function (t) {
      return e.apply(this, arguments);
    };
  }(), function (e) {
    return Promise.reject(e);
  }), client.interceptors.response.use(function (e) {
    var t = e.data.status;
    if (e.data.rule) localStorage.setItem("menuList", JSON.stringify(e.data.rule));
    if (t && !e.config?.localStatuses?.includes(t)) switch (t) {
      case 200:
        break;
      case 302:
        ElementUI["Message"].error("系统未初始化，请在服务器配置 .env 后运行 php artisan zjmf:install。");
        break;
      case 307:
        routerModule["a"].replace({
          path: "/system-message"
        });
        break;
      case 400:
        break;
      case 401:
        "certifi_person_detail" !== e.data.identify && "clients_services" !== e.data.identify && "list_ticket_status" !== e.data.identify && "download_ticket_attachment" !== e.data.identify && (localStorage.setItem("noPowerName", e.data.name), routerModule["a"].replace({
          name: "Forbidden",
          params: {
            name: e.data.name,
            method: e.config.method
          }
        }));
        break;
      case 403:
        break;
      case 404:
        routerModule["a"].replace({
          path: "/404"
        });
        break;
      case 405:
        routerModule["a"].replace({
          path: "/login"
        });
        break;
      case 406:
        break;
      case 409:
        routerModule["a"].replace({
          path: "/"
        });
        break;
      case 410:
        break;
      case 422:
        break;
      case 500:
        alert("访问失败, 请重试!");
        break;
      case 501:
        break;
      case 502:
        break;
      case 503:
        break;
      case 504:
        break;
      case 505:
        break;
    }
    return e;
  }, function (e) {
    // Axios 0.19.2 Cancel is a plain object, not an Error: it carries neither name nor
    // stack, so Playwright's pageerror can only report it as a minified single letter.
    // Give route-leave cancellations a stable Error identity so the acceptance sweep can
    // tell "the user navigated away" from a genuine uncaught error.
    if (e && e.__CANCEL__ && "路由跳转取消请求" === e.message) {
      var routeCancel = new Error("RouteCancel: 路由跳转取消请求");
      routeCancel.name = "RouteCancel";
      routeCancel.__CANCEL__ = !0;
      return Promise.reject(routeCancel);
    }
    // Same-page de-duplication cancellations stay as they are: callers rely on the
    // original Cancel object shape for their loading state.
    return -1 !== e.toString().indexOf("Network Error") && ElementUI["Message"].error("网络开小差啦，请更换网络或者稍后再试"), e.config && -1 !== e.config.url.indexOf("system/autoupdate") && "Network Error" === e.message && (ElementUI["Message"].error("网络开小差啦，请更换网络或者稍后再试"), setTimeout(function () {
      location.reload();
    }, 2e3)), Promise.reject(e);
  }), exports["a"] = client;
}
