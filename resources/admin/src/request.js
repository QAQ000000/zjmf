// Baseline module a27e in js/app~5a11b65b.94a330a1.js:1:90640
export default function (module, exports, requireModule) {
  "use strict";

  requireModule("4160"), requireModule("c975"), requireModule("a15b"), requireModule("b0c0"), requireModule("d3b7"), requireModule("ac1f"), requireModule("25f0"), requireModule("5319"), requireModule("1276"), requireModule("159b");
  var c = requireModule("53ca"),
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
    h = async function (t) {
      if (!(t.data instanceof FormData) && !Object(s["d"])(t.data)) {
        if ("object" === Object(c["a"])(t.data) || -1 == t.data.indexOf("&")) {
          const data = JSON.parse(JSON.stringify(t.data));
          for (const key in data) {
            if (!Object(s["d"])(data[key]) && 13 === data[key].toString().length && data[key] % 1e3 === 0) data[key] /= 1e3;
          }
          t.data = data;
        } else {
          let data = "";
          t.data.split("&").forEach(function (entry) {
            if (-1 != entry.indexOf("=")) {
              const pair = entry.split("=");
              if (13 === pair[1].toString().length && parseInt(pair[1]) % 1e3 === 0) pair[1] /= 1e3;
              data += pair.join("=") + "&";
            }
          });
          t.data = data.substr(0, data.length - 1);
        }
      }
      if (!Object(s["d"])(t.params)) {
        const params = JSON.parse(JSON.stringify(t.params));
        for (const key in params) {
          if (!Object(s["d"])(params[key]) && 13 === params[key].toString().length && params[key] % 1e3 === 0) params[key] /= 1e3;
        }
        t.params = params;
      }
    };
  client.interceptors.request.use(async function (t) {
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
    const key = m(t, !0);
    if (!allowParallel) b(key, !0);
    t.cancelToken = new g(function (cancel) {
      pendingRequests[key] = cancel;
      storeModule["a"].commit("pushToken", {cancelToken: cancel});
      window.cancel = cancel;
    });
    if (t.params) {
      localStorage.getItem("lang_first");
      t.params.request_time = new Date().getTime();
      t.params.languagesys = localStorage.getItem("zjmf_lang_type");
    } else {
      localStorage.getItem("lang_first");
      t.params = {
        request_time: new Date().getTime(),
        languagesys: localStorage.getItem("zjmf_lang_type")
      };
    }
    await h(t);
    return t;
  }, function (e) {
    return Promise.reject(e);
  }), client.interceptors.response.use(function (e) {
    var t = e.data.status;
    if (Object.prototype.hasOwnProperty.call(e.data, "rule")) requireModule("admin-menu").cacheMenus(e.data.rule, storeModule["a"]);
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
