// Baseline module 56d7 in js/app~5a11b65b.94a330a1.js:1:49818
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  requireModule("e260"), requireModule("e6cf"), requireModule("cca6"), requireModule("a79d");
  var c = requireModule("bc3a"),
    o = requireModule.n(c),
    d = (requireModule("0fae"), requireModule("c1df")),
    a = requireModule.n(d),
    r = requireModule("4328"),
    f = requireModule.n(r),
    VueModule = requireModule("2b0e"),
    AppModule = requireModule("3dfd"),
    ElementUI = (requireModule("aede"), requireModule("e382"), requireModule("063f"), requireModule("c96a"), requireModule("5c96")),
    l = requireModule("b2d6"),
    m = requireModule.n(l),
    p = (requireModule("f0d9"), requireModule("c87b")),
    g = requireModule.n(p),
    b = requireModule("4897"),
    h = requireModule.n(b),
    C = requireModule("dc57");
  Object.assign(VueModule["default"].prototype, __adminRichContent);
  // Element UI uploads submit through a native XHR instead of the Axios client.
  const uploadProps = ElementUI["Upload"].components.Upload.props;
  const uploadRequest = uploadProps.httpRequest.default;
  uploadProps.httpRequest.default = function (options) {
    if (new URL(options.action, document.baseURI).origin === location.origin) {
      const cookie = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
      if (cookie) {
        options.headers = {...options.headers, "X-XSRF-TOKEN": decodeURIComponent(cookie[1])};
      }
    }
    return uploadRequest(options);
  };
  VueModule["default"].use(ElementUI["Transfer"]), VueModule["default"].use(ElementUI["TimeSelect"]), VueModule["default"].use(ElementUI["Button"]), VueModule["default"].use(ElementUI["Container"]), VueModule["default"].use(ElementUI["Header"]), VueModule["default"].use(ElementUI["Aside"]), VueModule["default"].use(ElementUI["Main"]), VueModule["default"].use(ElementUI["Footer"]), VueModule["default"].use(ElementUI["Menu"]), VueModule["default"].use(ElementUI["Submenu"]), VueModule["default"].use(ElementUI["MenuItemGroup"]), VueModule["default"].use(ElementUI["MenuItem"]), VueModule["default"].use(ElementUI["Form"]), VueModule["default"].use(ElementUI["FormItem"]), VueModule["default"].use(ElementUI["Input"]), VueModule["default"].use(ElementUI["Row"]), VueModule["default"].use(ElementUI["Col"]), VueModule["default"].use(ElementUI["Checkbox"]), VueModule["default"].use(ElementUI["CheckboxGroup"]), VueModule["default"].use(ElementUI["Card"]), VueModule["default"].use(ElementUI["Table"]), ElementUI["Table"].props.border.default = !0, ElementUI["Table"].props.headerRowClassName.default = "publicHeaderStyle", VueModule["default"].use(ElementUI["TableColumn"]), VueModule["default"].use(ElementUI["Tag"]), VueModule["default"].use(ElementUI["Link"]), ElementUI["Link"].props.type.default = "primary", VueModule["default"].use(ElementUI["Tabs"]), VueModule["default"].use(ElementUI["TabPane"]), VueModule["default"].use(ElementUI["Select"]), VueModule["default"].use(ElementUI["Option"]), VueModule["default"].use(ElementUI["OptionGroup"]), VueModule["default"].use(ElementUI["Cascader"]), VueModule["default"].use(ElementUI["Pagination"]), ElementUI["Pagination"].props.background.default = !0, ElementUI["Pagination"].props.pagerCount.default = 5, VueModule["default"].use(ElementUI["ColorPicker"]), VueModule["default"].use(ElementUI["InputNumber"]), VueModule["default"].use(ElementUI["Upload"]), VueModule["default"].use(ElementUI["Dialog"]), VueModule["default"].use(ElementUI["Divider"]), VueModule["default"].use(ElementUI["Popover"]), ElementUI["Popover"].props.closeDelay.default = 50, VueModule["default"].use(ElementUI["RadioGroup"]), VueModule["default"].use(ElementUI["RadioButton"]), VueModule["default"].use(ElementUI["Radio"]), VueModule["default"].use(ElementUI["DatePicker"]), VueModule["default"].use(ElementUI["Switch"]), VueModule["default"].use(ElementUI["Tooltip"]), VueModule["default"].use(ElementUI["Tree"]), VueModule["default"].use(ElementUI["Slider"]), VueModule["default"].use(ElementUI["Dropdown"]), VueModule["default"].use(ElementUI["DropdownItem"]), VueModule["default"].use(ElementUI["DropdownMenu"]), VueModule["default"].use(ElementUI["Backtop"]), VueModule["default"].use(ElementUI["Progress"]), VueModule["default"].use(ElementUI["Alert"]), VueModule["default"].use(ElementUI["Rate"]), VueModule["default"].use(ElementUI["Badge"]), VueModule["default"].use(ElementUI["Scrollbar"]), VueModule["default"].use(ElementUI["Autocomplete"]), VueModule["default"].use(ElementUI["Loading"].directive), VueModule["default"].use(ElementUI["InfiniteScroll"]), VueModule["default"].use(ElementUI["Carousel"]), VueModule["default"].use(ElementUI["CarouselItem"]), VueModule["default"].use(ElementUI["Image"]), VueModule["default"].use(ElementUI["Collapse"]), VueModule["default"].use(ElementUI["CollapseItem"]), VueModule["default"].use(ElementUI["Popconfirm"]), VueModule["default"].use(ElementUI["Timeline"]), VueModule["default"].use(ElementUI["TimelineItem"]), VueModule["default"].use(ElementUI["Avatar"]), VueModule["default"].use(ElementUI["TimePicker"]), VueModule["default"].use(ElementUI["Calendar"]), VueModule["default"].use(ElementUI["PageHeader"]), "US" == localStorage.getItem("zjmf_lang_type") ? h.a.use(m.a) : "HK" == localStorage.getItem("zjmf_lang_type") && h.a.use(g.a), VueModule["default"].prototype.$message = ElementUI["Message"], VueModule["default"].prototype.$confirm = ElementUI["MessageBox"].confirm, VueModule["default"].prototype.$alert = ElementUI["MessageBox"].alert, VueModule["default"].prototype.$prompt = ElementUI["MessageBox"].prompt, VueModule["default"].prototype.$notify = ElementUI["Notification"], VueModule["default"].prototype.$loading = ElementUI["Loading"].service, ElementUI["Dialog"].props.closeOnClickModal.default = !1;
  VueModule["default"].component("log-description", {
    functional: true,
    props: {
      parts: Array,
      text: String
    },
    render(createElement, {data, props}) {
      const children = Array.isArray(props.parts)
        ? props.parts.map(part => {
          if (!part || typeof part.text !== "string") return "";
          const to = part.to;
          if (!to || typeof to.path !== "string" || !/^\/[a-z0-9_-]+(?:\/[a-z0-9_-]+)*$/i.test(to.path)) {
            return part.text;
          }
          return createElement("router-link", {
            class: "el-link el-link--primary is-underline",
            props: {to}
          }, [part.text]);
        })
        : [props.text];
      return createElement("span", {...data, style: "white-space: pre-wrap"}, children);
    }
  });
  var S = document.body.offsetWidth,
    P = S < 900;
  function L() {
    S = document.body.offsetWidth, ElementUI["Pagination"].props.background.default = !P, ElementUI["Pagination"].props.small.default = P;
  }
  P && L(), addEventListener("resize", Object(C["a"])(L, 200));
  var routerModule = requireModule("a18c"),
    storeModule = requireModule("4360"),
    vueMetaModule = requireModule("58ca"),
    k = requireModule("bd89"),
    apiBaseModule = (requireModule("8aa1"), requireModule("dee4"));
  function M(e) {
    var t = new Date(e).getTime(),
      n = 6e4,
      c = 60 * n,
      o = 24 * c,
      d = 30 * o,
      a = new Date().getTime(),
      r = a - t,
      f = r / d,
      i = r / (7 * o),
      u = r / o,
      s = r / c,
      l = r / n,
      m = function (e) {
        return e < 10 ? "0" + e : e;
      };
    return r < 0 ? parseInt(-u) + window.zjmf_cw_lang.dayLater : f > 12 ? function () {
      var e = new Date(t);
      return e.getFullYear() + window.zjmf_cw_lang.year + m(e.getMonth() + 1) + window.zjmf_cw_lang.month + m(e.getDate()) + window.zjmf_cw_lang.a_day;
    }() : f >= 1 ? parseInt(f) + window.zjmf_cw_lang.month_ago : i >= 1 ? parseInt(i) + window.zjmf_cw_lang.week_ago : u >= 1 ? parseInt(u) + window.zjmf_cw_lang.day_ago : s >= 1 ? parseInt(s) + window.zjmf_cw_lang.hour_ago : l >= 1 ? parseInt(l) + window.zjmf_cw_lang.minute_ago : window.zjmf_cw_lang.just_now;
  }
  var I = requireModule("fa7d"),
    E = requireModule("313e"),
    O = requireModule.n(E),
    D = requireModule("4eb5"),
    T = requireModule.n(D),
    R = (requireModule("7bec"), requireModule("b625"), requireModule("1c8b")),
    N = requireModule.n(R),
    F = (requireModule("b113"), requireModule("9955")),
    _ = requireModule.n(F),
    B = requireModule("2ef0"),
    j = requireModule.n(B);
  function W(e) {
    var t = sessionStorage.getItem("sessionSelect");
    return null != t ? JSON.parse(t).keyName == e ? JSON.parse(t) : (sessionStorage.removeItem("sessionSelect"), null) : null;
  }
  function G(e) {
    sessionStorage.setItem("sessionSelect", JSON.stringify(e));
  }
  function Q(e) {
    var t = sessionStorage.getItem("sessionSelectTwo");
    return null != t ? JSON.parse(t).keyName == e ? JSON.parse(t) : (sessionStorage.removeItem("sessionSelectTwo"), null) : null;
  }
  function x(e) {
    sessionStorage.setItem("sessionSelectTwo", JSON.stringify(e));
  }
  var H = requireModule("6944"),
    z = requireModule.n(H);
  requireModule("0808");
  VueModule["default"].use(z.a), z.a.setDefaults({
    Options: {
      inline: !0,
      button: !0,
      navbar: !0,
      title: !0,
      toolbar: !0,
      tooltip: !0,
      movable: !0,
      zoomable: !0,
      rotatable: !0,
      scalable: !0,
      transition: !0,
      fullscreen: !0,
      keyboard: !0,
      url: "data-source"
    }
  }), VueModule["default"].prototype.$sessionSet = G, VueModule["default"].prototype.$sessionGet = W, VueModule["default"].prototype.$sessionSetTwo = x, VueModule["default"].prototype.$sessionGetTwo = Q, VueModule["default"].prototype.$eventBus = new VueModule["default"](), VueModule["default"].prototype.$echarts = O.a, VueModule["default"].use(_.a, {
    name: "custom",
    lodash: j.a
  }), VueModule["default"].use(N.a), VueModule["default"].use(k["a"]), VueModule["default"].use(vueMetaModule["a"], {
    refreshOnceOnNavigation: !0
  }), VueModule["default"].use(T.a), VueModule["default"].prototype.$moment = a.a, VueModule["default"].prototype.$axios = o.a, VueModule["default"].prototype.$timeDiff = M, VueModule["default"].prototype.$baseUrl = apiBaseModule["a"], VueModule["default"].prototype.$qs = f.a, VueModule["default"].prototype.$hiddenFunc = !1, VueModule["default"].prototype.$hiddenPromo = !0, VueModule["default"].prototype.$height = window.innerHeight, VueModule["default"].prototype.$valIsNull = I["d"], VueModule["default"].prototype.$urlUpdate = I["c"], VueModule["default"].prototype.$arrangeUrl = I["a"], VueModule["default"].prototype.$lang = window.zjmf_cw_lang;
  var U = "zh-cn";
  "US" === window.zjmf_cw_lang.display_flag ? U = "en" : "HK" === window.zjmf_cw_lang.display_flag && (U = "zh-hk"), a.a.locale(U), VueModule["default"].config.productionTip = !1, new VueModule["default"]({
    router: routerModule["a"],
    store: storeModule["a"],
    render: function (e) {
      return e(AppModule["a"]);
    }
  }).$mount("#app");
}
