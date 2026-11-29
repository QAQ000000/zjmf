<template>
<div class="home">
  <el-container>
    <el-header class="home_header">
      <Top></Top>
    </el-header>
    <el-container class="aside_box">
      <el-aside v-if="screenWidth &gt;= 1170 &amp;&amp; showAside &amp;&amp; listener &amp;&amp; leftAllShow" class="home_aside" width="200px">
        <Aside></Aside>
      </el-aside>
      <img v-if="screenWidth &gt;= 1170 &amp;&amp; showAside &amp;&amp; listener &amp;&amp; leftAllShow" class="fold" src="img/fold.4a01f39e.svg" height="30" alt="" @click="showAside = false">
      <img v-if="screenWidth &gt;= 1170 &amp;&amp; !showAside &amp;&amp; listener &amp;&amp; leftAllShow" class="unfold" src="img/unfold.17d4d669.svg" height="30" alt="" @click="showAside = true">
      <el-container>
        <el-main class="home_main" :style='{   padding: noCardPage ? "0" : "25px 20px 0" }'>
          <div v-if="noCardPage" style="min-height: 96%">
            <transition name="fade-transform" mode="out-in">
              <router-view></router-view>
            </transition>
          </div>
          <el-card v-else class="home_main_card">
            <transition name="fade-transform" mode="out-in">
              <router-view :key="$route.fullPath"></router-view>
            </transition>
          </el-card>
          <div class="home_footer">{{ $lang.company_system }}</div>
        </el-main>
      </el-container>
    </el-container>
  </el-container>
  <el-backtop target=".home_main" :visibility-height="200" :right="40" :bottom="40">
    <i class="el-icon-caret-top"></i>
  </el-backtop>
</div>
</template>

<legacy-template index="2">
<div class="aside">
  <el-menu class="aside__menu" :default-active="activeNav" active-text-color="#3673ff" text-color="#333" background-color="#fff" :default-openeds="openMenu">
    <div v-for="(e, i) in menuList" :key="i + e.url">
      <el-submenu v-if="e.list &amp;&amp; (0 == license_type &amp;&amp; e.title != $lang.invoice_and_contract || 1 == license_type)" :index="i.toString()" :show-timeout="0" :hide-timeout="0">
        <template slot="title">
          <span class="menu-title">{{ e.title }}</span>
        </template>
        <div v-for="(e, i) in e.list" :key="i">
          <div v-if="!e.list">
            <router-link v-if='"customer-add" === e.url' :to='{   name: "customerAdd" }'>
              <el-menu-item :index='e.url ? e.url : ""'>
                <span class="menu-content">{{ e.title }}</span>
              </el-menu-item>
            </router-link>
            <router-link v-else-if='"add-order" === e.url' :to='{   name: "addOrder" }'>
              <el-menu-item :index='e.url ? e.url : ""'>
                <span class="menu-content">{{ e.title }}</span>
              </el-menu-item>
            </router-link>
            <router-link v-else :to='e.url ? e.url : ""'>
              <el-menu-item v-if='0 == license_type &amp;&amp; e.title != $lang.invoice_settings &amp;&amp; "/contracts_setting" != e.url &amp;&amp; "/credit-management" != e.url &amp;&amp; "/credit-setting" != e.url || 1 == license_type' :index='e.url ? e.url : ""'>
                <span class="menu-content">{{ e.title }} <span v-if="!(479 != e.id || $store.state.isFirstVersion)" class="first-version-dot"></span></span>
              </el-menu-item>
            </router-link>
          </div>
        </div>
      </el-submenu>
      <router-link v-if="!e.list" :to='e.url ? e.url : ""'>
        <el-menu-item :index='e.url ? e.url : ""'>
          <span class="menu-content">{{ e.title }}</span>
        </el-menu-item>
      </router-link>
    </div>
  </el-menu>
  <div class="search_box">
    <el-form ref="elForm" :model="formData" :rules="rules" size="small" :label-width="null">
      <div class="merge">
        <el-form-item label="" prop="first">
          <el-select :style='{   width: "80px" }' :placeholder='$lang.please_choose + "..."' @change="firstChange" v-model="formData.first">
            <el-option v-for="(t, e) in firstOptions" :key="e" :label="t.value" :value="t.name" :disabled="t.disabled"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item label="" prop="second">
          <el-select :style='{   width: "80px" }' value-key="name" :placeholder='$lang.please_choose + "..."' @change="secondChange" v-model="formData.second">
            <el-option v-for="(t, e) in secondOptions" :key="e" :label="t.value" :value="t" :disabled="t.disabled"></el-option>
          </el-select>
        </el-form-item>
      </div>
      <el-form-item class="third_row" label="" prop="third">
        <el-select v-if="1 === showSelect" :style='{   width: "120px" }' :placeholder='$lang.please_choose + "..."' v-model="formData.third">
          <el-option v-for="(t, e) in thirdOptions" :key="e" :label="t.label" :value="t.value" :disabled="t.disabled"></el-option>
        </el-select>
        <el-input v-if="2 === showSelect" :style='{   width: "120px" }' :placeholder="$lang.advanced_search" clearable="" v-model="formData.third"></el-input>
        <el-date-picker v-if="3 === showSelect" :style='{   width: "120px" }' type="datetime" format="yyyy-MM-dd" value-format="timestamp" :placeholder="$lang.please_select_date" clearable="" v-model="formData.third"></el-date-picker>
        <el-select v-if="4 === showSelect" :style='{   width: "120px" }' filterable="" :placeholder="$lang.please_choose" v-model="formData.third">
          <el-option-group v-for="e in thirdOptions" :key="e.label" :label="e.label">
            <el-option v-for="(t, e) in e.clild" :key="t.value + e" :label="t.label" :value="t.value"></el-option>
          </el-option-group>
        </el-select>
        <el-select v-if="5 === showSelect" :style='{   width: "120px" }' multiple="" collapse-tags="" :placeholder='$lang.please_choose + "..."' v-model="formData.third">
          <el-option v-for="(t, e) in thirdOptions" :key="e" :label="t.label" :value="t.value" :disabled="t.disabled"></el-option>
        </el-select>
        <el-button class="search_btn fr" size="small" :loading="loading" @click="searchBtnSub">
          <i class="el-icon-search"></i>
        </el-button>
      </el-form-item>
    </el-form>
  </div>
</div>
</legacy-template>

<script>
// Baseline module 7abe in js/Home~f71cff67.2d110421.js:1:2905
// Render 1 provenance: Recompiled render differs from baseline
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  var i = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (requireModule("caad"), requireModule("b0c0"), requireModule("ac1f"), requireModule("1276"), function () {
      var t = this,
        e = t.$createElement,
        i = t._self._c || e;
      return i("div", {
        staticClass: "top"
      }, [i("div", {
        staticClass: "top_logo"
      }, [t.isPhoneNav ? i("span", [i("div", {
        staticClass: "menu cross menu--1"
      }, [i("label", {
        staticClass: "more--label"
      }, [i("input", {
        directives: [{
          name: "model",
          rawName: "v-model",
          value: t.isShowPhoneNav,
          expression: "isShowPhoneNav"
        }],
        staticClass: "more--input",
        attrs: {
          type: "checkbox"
        },
        domProps: {
          checked: Array.isArray(t.isShowPhoneNav) ? t._i(t.isShowPhoneNav, null) > -1 : t.isShowPhoneNav
        },
        on: {
          change: function (e) {
            var a = t.isShowPhoneNav,
              i = e.target,
              s = !!i.checked;
            if (Array.isArray(a)) {
              var n = null,
                r = t._i(a, n);
              i.checked ? r < 0 && (t.isShowPhoneNav = a.concat([n])) : r > -1 && (t.isShowPhoneNav = a.slice(0, r).concat(a.slice(r + 1)));
            } else t.isShowPhoneNav = s;
          }
        }
      }), i("svg", {
        attrs: {
          viewBox: "0 0 100 100",
          width: "100px",
          xmlns: "http://www.w3.org/2000/svg"
        }
      }, [i("circle", {
        attrs: {
          cx: "50",
          cy: "50",
          r: "25"
        }
      }), i("path", {
        staticClass: "line--1",
        attrs: {
          d: "M0 40h62c13 0 6 28-4 18L35 35"
        }
      }), i("path", {
        staticClass: "line--2",
        attrs: {
          d: "M0 50h70"
        }
      }), i("path", {
        staticClass: "line--3",
        attrs: {
          d: "M0 60h62c13 0 6-28-4-18L35 65"
        }
      })])])])]) : i("img", {
        staticClass: "cursor-pointer",
        attrs: {
          src: requireModule("6723"),
          alt: "",
          height: "30"
        },
        on: {
          click: t.toHome
        }
      })]), i("transition", {
        attrs: {
          name: "fade"
        }
      }, [t.isPhoneNav && t.isShowPhoneNav ? i("div", {
        staticClass: "masking",
        on: {
          click: t.handleClickMask
        }
      }) : t._e()]), i("transition", {
        attrs: {
          name: "fade"
        }
      }, [i("div", {
        directives: [{
          name: "show",
          rawName: "v-show",
          value: t.isPhoneNav && t.isShowPhoneNav,
          expression: "isPhoneNav && isShowPhoneNav"
        }],
        staticClass: "top_phone_navs"
      }, [i("el-menu", {
        staticClass: "el-menu-vertical-demo",
        attrs: {
          collapse: t.isCollapse,
          "collapse-transition": !1,
          "default-active": t.$route.path,
          mode: "vertical",
          "unique-opened": "",
          "background-color": "#fff",
          "text-color": "#666",
          "active-text-color": "#2f54ea"
        }
      }, t._l(t.menuList, function (e, a) {
        return i("el-submenu", {
          key: a,
          attrs: {
            index: a.toString()
          }
        }, [e.list ? i("template", {
          staticStyle: {
            "font-size": "14px !important"
          },
          slot: "title"
        }, [t._v(t._s(e.title))]) : t._e(), e.list ? i("div", {}, t._l(e.list, function (e, s) {
          return i("div", {
            key: s
          }, [e.list ? t._e() : i("div", ["customer-add" === e.url ? i("router-link", {
            attrs: {
              to: {
                name: "customerAdd"
              }
            }
          }, [i("el-menu-item", {
            attrs: {
              index: e.url ? e.url : ""
            }
          }, [i("span", {
            staticClass: "spanMenu"
          }, [t._v(t._s(e.title))])])], 1) : "add-order" === e.url ? i("router-link", {
            attrs: {
              to: {
                name: "addOrder"
              }
            }
          }, [i("el-menu-item", {
            attrs: {
              index: e.url ? e.url : ""
            }
          }, [i("span", {
            staticClass: "spanMenu"
          }, [t._v(t._s(e.title))])])], 1) : "plugins" === e.name ? i("a", {
            attrs: {
              href: e.url ? e.url + "?languagesys=" + t.zjmf_lang_type : ""
            }
          }, [i("el-menu-item", {
            attrs: {
              index: e.url ? e.url : ""
            }
          }, [i("span", {
            staticClass: "spanMenu"
          }, [t._v(t._s(e.title))])])], 1) : 1905 === e.id || 1906 === e.id || 1907 === e.id || 1903 === e.id || 2042 === e.id ? i("a", {
            attrs: {
              href: "javascript:void(0);"
            },
            on: {
              click: function (a) {
                return t.phoneClick(e);
              }
            }
          }, [i("el-menu-item", {
            attrs: {
              index: e.url ? e.url : ""
            }
          }, [i("span", {
            staticStyle: {
              "font-size": "26px"
            }
          }, [t._v("·")]), i("el-tooltip", {
            attrs: {
              effect: "light",
              content: e.title,
              placement: "right"
            }
          }, [i("span", {
            staticClass: "spanMenu"
          }, [t._v(t._s(e.title) + " ")])])], 1)], 1) : i("router-link", {
            attrs: {
              to: e.url ? e.url : ""
            }
          }, [i("el-menu-item", {
            attrs: {
              index: e.url ? e.url : ""
            }
          }, [i("span", {
            staticClass: "spanMenu"
          }, [t._v(t._s(e.title))])])], 1)], 1), e.list ? i("div", [i("el-submenu", {
            staticStyle: {
              "font-size": "50px"
            },
            attrs: {
              index: a.toString() + "-" + s.toString()
            }
          }, [i("template", {
            slot: "title"
          }, [i("el-tooltip", {
            attrs: {
              effect: "light",
              content: e.title,
              placement: "right"
            }
          }, [i("span", {
            staticClass: "spanTitleMenu"
          }, [t._v(t._s(e.title))])])], 1), t._l(e.list, function (e, a) {
            return i("div", {
              key: a
            }, [e.list ? i("el-submenu", {
              staticStyle: {
                "font-size": "50px"
              },
              attrs: {
                index: s.toString() + "-" + a.toString()
              }
            }, [i("template", {
              slot: "title"
            }, [i("el-tooltip", {
              attrs: {
                effect: "light",
                content: e.title,
                placement: "right"
              }
            }, [i("span", {
              staticClass: "spanTitleMenu"
            }, [t._v(t._s(e.title) + " ")])])], 1), t._l(e.list, function (e, a) {
              return i("router-link", {
                key: a,
                attrs: {
                  to: e.url ? e.url : ""
                },
                nativeOn: {
                  click: function (a) {
                    return t.phoneClick(e);
                  }
                }
              }, [i("el-menu-item", {
                key: a,
                attrs: {
                  index: e.url ? e.url : ""
                }
              }, [i("span", {
                staticStyle: {
                  "font-size": "26px"
                }
              }, [t._v("·")]), i("el-tooltip", {
                attrs: {
                  effect: "light",
                  content: e.title,
                  placement: "right"
                }
              }, [i("span", {
                staticClass: "spanMenu"
              }, [t._v(t._s(e.title))])])], 1)], 1);
            })], 2) : i("div", [1905 !== e.id && 1906 !== e.id && 1907 !== e.id && 1903 !== e.id && 2042 !== e.id ? i("router-link", {
              attrs: {
                to: e.url ? e.url : ""
              }
            }, [i("el-menu-item", {
              attrs: {
                index: e.url ? e.url : ""
              }
            }, [i("span", {
              staticStyle: {
                "font-size": "26px"
              }
            }, [t._v("·")]), i("el-tooltip", {
              attrs: {
                effect: "light",
                content: e.title,
                placement: "right"
              }
            }, [i("span", {
              staticClass: "spanMenu"
            }, [t._v(t._s(e.title) + " ")])])], 1)], 1) : i("a", {
              attrs: {
                href: "javascript:void(0);"
              },
              on: {
                click: function (a) {
                  return t.phoneClick(e);
                }
              }
            }, [i("el-menu-item", {
              attrs: {
                index: e.url ? e.url : ""
              }
            }, [i("span", {
              staticStyle: {
                "font-size": "26px"
              }
            }, [t._v("·")]), i("el-tooltip", {
              attrs: {
                effect: "light",
                content: e.title,
                placement: "right"
              }
            }, [i("span", {
              staticClass: "spanMenu"
            }, [t._v(t._s(e.title))])])], 1)], 1)], 1)], 1);
          })], 2)], 1) : t._e()]);
        }), 0) : t._e()], 2);
      }), 1)], 1)]), i("div", {
        directives: [{
          name: "show",
          rawName: "v-show",
          value: !t.isPhoneNav,
          expression: "!isPhoneNav"
        }],
        staticClass: "top_navs",
        style: "US" == t.zjmf_lang_type ? "padding-left:0px;" : ""
      }, [i("ul", t._l(t.menuList, function (e, a) {
        return i("li", {
          key: a,
          staticClass: "fl ",
          class: {
            "menu-active": e.active,
            mr10I: t.mrNone || "US" == t.zjmf_lang_type
          },
          on: {
            mouseup: function (a) {
              return t.navHandleClick(e, a);
            }
          }
        }, [6 === e.id || 1897 === e.id || 1895 === e.id || 1904 === e.id ? i("el-menu", {
          staticClass: "menu-nav",
          attrs: {
            "default-active": t.activeIndex,
            mode: "horizontal"
          }
        }, [i("el-submenu", {
          attrs: {
            index: e.type,
            "popper-class": "menu-sub-nav"
          }
        }, [i("template", {
          slot: "title"
        }, [t._v(t._s(e.title) + " "), 6 !== e.id || t.$store.state.isFirstVersion ? t._e() : i("span", {
          staticClass: "first-version-dot"
        })]), t._l(e.list, function (a) {
          return i("el-menu-item", {
            key: a.id,
            class: a.active ? "sub-active" : "",
            attrs: {
              index: a.type
            }
          }, [[1905 !== a.id && 1906 !== a.id && 1907 !== a.id && 1903 !== a.id && 2041 !== a.id ? i("router-link", {
            staticClass: "firstlevel",
            staticStyle: {
              color: "#333",
              "font-weight": "400",
              width: "100%"
            },
            attrs: {
              to: a.url || ""
            },
            nativeOn: {
              click: function (i) {
                return t.linkClick(a, i, e);
              }
            }
          }, [t._v(t._s(a.title) + " "), 1909 !== a.id || t.$store.state.isFirstVersion ? t._e() : i("span", {
            staticClass: "first-version-dot"
          })]) : i("a", {
            staticClass: "firstlevel",
            staticStyle: {
              color: "#333",
              "font-weight": "400",
              width: "100%",
              height: "100%",
              display: "block"
            },
            attrs: {
              href: "javascript:void(0);"
            },
            on: {
              click: function (i) {
                return t.linkClick(a, i, e);
              }
            }
          }, [t._v(t._s(a.title) + " "), 1909 !== a.id || t.$store.state.isFirstVersion ? t._e() : i("span", {
            staticClass: "first-version-dot"
          })])]], 2);
        })], 2)], 1) : ["plugins" != e.name ? i("router-link", {
          staticClass: "firstlevel",
          staticStyle: {
            color: "#fff",
            width: "100%",
            height: "100%",
            display: "block"
          },
          attrs: {
            to: e.url || ""
          }
        }, [t._v(t._s(e.title) + " ")]) : i("a", {
          staticClass: "firstlevel",
          staticStyle: {
            color: "#fff",
            width: "100%",
            height: "100%",
            display: "block"
          },
          attrs: {
            href: e.url + "?languagesys=" + t.zjmf_lang_type
          }
        }, [t._v(t._s(e.title))])]], 2);
      }), 0)]), i("el-row", {
        staticClass: "top_btns",
        attrs: {
          type: "flex",
          justify: "end"
        }
      }, [i("el-col", {
        staticClass: "custom-input-box",
        attrs: {
          xs: 6,
          sm: 10
        }
      }, [i("el-autocomplete", {
        staticClass: "top-search",
        staticStyle: {
          "max-width": "220px"
        },
        attrs: {
          "trigger-on-focus": !1,
          "prefix-icon": "el-icon-search",
          size: "small",
          "fetch-suggestions": t.querySearchAsync,
          placeholder: t.$lang.please_search
        },
        on: {
          select: t.handleSelect
        },
        scopedSlots: t._u([{
          key: "default",
          fn: function (e) {
            return [e.item.groupname ? i("div", {
              staticClass: "searchTitle"
            }, [t._v(" " + t._s(e.item.groupname) + " ")]) : i("div", {
              staticClass: "search_inner"
            }, [i("el-row", [i("el-col", {
              staticClass: "colhidden"
            }, [i("span", {
              staticStyle: {
                "font-weight": "700"
              }
            }, [t._v(t._s(e.item.values1))]), i("span", {
              staticStyle: {
                color: "#999"
              }
            }, [t._v(t._s(e.item.values2 ? " " + e.item.values2 : ""))])])], 1), i("el-row", [i("el-col", {
              staticClass: "colhidden"
            }, [i("span", [t._v(t._s(e.item.values3))]), i("span", [t._v(t._s(e.item.id ? " #" + e.item.id : ""))])])], 1), i("div", {
              staticClass: "search_inner_status",
              style: {
                color: e.item.status_color
              }
            }, [t._v(t._s(e.item.status))])], 1)];
          }
        }]),
        model: {
          value: t.topSearch,
          callback: function (e) {
            t.topSearch = e;
          },
          expression: "topSearch"
        }
      })], 1), i("el-dropdown", {
        staticClass: "country-dropdown",
        on: {
          command: t.countryChange
        }
      }, [i("span", {
        staticStyle: {
          color: "#fff",
          cursor: "pointer"
        }
      }, [i("img", {
        staticClass: "show-country-img",
        attrs: {
          src: t.showCountryImg
        }
      })]), t.$valIsNull(t.langList) ? i("el-dropdown-menu", {
        attrs: {
          slot: "dropdown"
        },
        slot: "dropdown"
      }, [i("el-dropdown-item", {
        attrs: {
          disabled: ""
        }
      }, [t._v(t._s(t.$lang.no_data))])], 1) : i("el-dropdown-menu", {
        attrs: {
          slot: "dropdown"
        },
        slot: "dropdown"
      }, t._l(t.langList, function (e) {
        return i("el-dropdown-item", {
          key: e.display_flag,
          staticClass: "lang-list",
          attrs: {
            command: e,
            disabled: e.display_flag == t.zjmf_lang_type
          }
        }, [i("img", {
          attrs: {
            src: e.country_imgUrl
          }
        }), i("span", [t._v(t._s(e.display_name))])]);
      }), 1)], 1), i("el-dropdown", {
        attrs: {
          placement: "bottom",
          trigger: "hover"
        },
        on: {
          command: t.handleCommand
        }
      }, [i("span", {
        staticClass: "user-logo\n        cursor-pointer"
      }, [t._v(t._s(t.user && t.user.user_nickname ? t.user.user_nickname.charAt(0).toUpperCase() : ""))]), i("el-dropdown-menu", {
        attrs: {
          slot: "dropdown"
        },
        slot: "dropdown"
      }, [i("el-dropdown-item", {
        attrs: {
          disabled: ""
        }
      }, [t._v(t._s(t.user ? t.user.user_nickname : ""))]), i("el-dropdown-item", {
        attrs: {
          command: "editPerson"
        }
      }, [t._v(t._s(t.$lang.change_password))]), i("el-dropdown-item", {
        attrs: {
          command: "logout"
        }
      }, [t._v(t._s(t.$lang.out_login))])], 1)], 1), t.isPhoneNav ? i("i", {
        staticClass: "el-icon-s-home cursor-pointer ml-20",
        staticStyle: {
          "font-size": "24px",
          color: "#fff"
        },
        on: {
          click: t.goHome
        }
      }) : t._e()], 1)], 1);
    }),
    r = [],
    o = (requireModule("99af"), requireModule("4160"), requireModule("c975"), requireModule("d81d"), requireModule("2532"), requireModule("466d"), requireModule("159b"), requireModule("96cf"), requireModule("1da1")),
    l = requireModule("7ded"),
    c = requireModule("f6b0"),
    u = (requireModule("019f3"), {
      data: function () {
        return {
          options: [],
          topSearch: "",
          mrNone: document.body.clientWidth < 1666,
          menuList: [],
          user: "",
          subActiveId: "",
          createdActive: "",
          activeIndex: "",
          common: null,
          screenWidth: document.body.clientWidth,
          isPhoneNav: !1,
          isCollapse: !1,
          isShowPhoneNav: !1,
          timeout: null,
          path: null,
          showCountryImg: requireModule("b91d"),
          langList: [],
          zjmf_lang_type: "",
          lang_file: requireModule("e02a")
        };
      },
      computed: {
        tempCommon: function () {
          return this.$store.state.common;
        },
        tempUser: function () {
          return this.$store.state.managerInfo;
        }
      },
      watch: {
        tempCommon: function (t) {
          this.common = t;
        },
        tempUser: function (t) {
          this.user = t;
        },
        screenWidth: {
          handler: function (t, e) {
            t >= 1298 ? this.isPhoneNav = !1 : (this.isPhoneNav = !0, this.isShowPhoneNav = !1), this.mrNone = !(t > 1666), t < 1620 && "US" == this.zjmf_lang_type && (this.isPhoneNav = !0);
          },
          immediate: !0,
          deep: !0
        },
        $route: function (t) {
          var e = this;
          (this.menuList || []).forEach(function (a) {
            "homePage" === t.name && e.$set(a, "active", !1), e.setAsideMenu(a, t);
          });
        }
      },
      methods: {
        setAsideMenu: function (t, e) {
          "/customer-list" === t.url && 1 === e.fullPath.indexOf("customer") && "/customer-product" !== e.fullPath && "/customer-custom" !== e.fullPath && "/customer-cancelreq" !== e.fullPath && "/new-customer" !== e.fullPath && "/customer-withdrawal" !== e.fullPath && "/customer-level" !== e.fullPath && "/customer-group" !== e.fullPath && this.navHandleClick(t, "page"), 1 === t.name.indexOf("Support") && 1 === e.fullPath.indexOf("ticket") && this.navHandleClick(t, "page"), "/business-statement" !== t.url || 1 !== e.fullPath.indexOf("business-statement") && 1 !== e.fullPath.indexOf("bill-management") && 1 !== e.fullPath.indexOf("customer-withdrawal") && 1 !== e.fullPath.indexOf("invoice-audit") && 1 !== e.fullPath.indexOf("contracts_audit") || this.navHandleClick(t, "page"), "/support-ticket" === t.url && 1 === e.fullPath.indexOf("support-ticket") && this.navHandleClick(t, "page"), "/general-settings/general" !== t.url || 1 !== e.fullPath.indexOf("sms-log") && 1 !== e.fullPath.indexOf("station-letter-log") && 1 !== e.fullPath.indexOf("api-log") && 1 !== e.fullPath.indexOf("system-log") && 1 !== e.fullPath.indexOf("system-admin-log") && 1 !== e.fullPath.indexOf("automatic-task-log") || this.navHandleClick(t, "page"), "/order-list" !== t.url || 1 !== e.fullPath.indexOf("customer-product") && 1 !== e.fullPath.indexOf("renewal-order") && 1 !== e.fullPath.indexOf("order-list") && 1 !== e.fullPath.indexOf("dcim-traffic-log") && 1 !== e.fullPath.indexOf("customer-cancelreq") || this.navHandleClick(t, "page"), "/timing-results" !== t.url || 1 !== e.fullPath.indexOf("statistics-taskQueue") && 1 !== e.fullPath.indexOf("revenue-ranking") || this.navHandleClick(t, "page"), "/zjmf-api" !== t.url || 1 !== e.fullPath.indexOf("resourcePool-taskQueue") && 1 !== e.fullPath.indexOf("configure-edit") && 1 !== e.fullPath.indexOf("commodity-product") && 1 !== e.fullPath.indexOf("commodity-taskQueue") && 1 !== e.fullPath.indexOf("munual-resource") && 1 !== e.fullPath.indexOf("supplier-order-list") && 1 !== e.fullPath.indexOf("task-queue") || this.navHandleClick(t, "page");
        },
        phoneClick: function (t) {
          2041 === t.id || "plugins" === t.name ? location.href = t.url + "?languagesys=" + this.zjmf_lang_type : 1905 !== t.id && 1906 !== t.id && 1907 !== t.id && 1903 !== t.id || (location.href = t.url);
        },
        linkClick: function (t, e, a) {
          t && t.id ? (this.navHandleClick(t, e, !0, a), t.active = !0) : (this.navHandleClick(e, t, !0, a), e.active = !0);
        },
        handleSelect: function (t) {
          t.groupname || "notFound" !== t.type && (this.$route.fullPath !== t.url.match(/#(\S*)/)[1] ? t.url && this.$router.push({
            path: t.url.split("#")[1]
          }) : this.$message.success(this.$lang.this_page_tips_text));
        },
        querySearchAsync: function (t, e) {
          var a = this;
          return Object(o["a"])(regeneratorRuntime.mark(function i() {
            var s, n, r, o, l, u, d, h;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  if (s = [], t || e(s), !(void 0 !== t && t.length > 0)) {
                    i.next = 14;
                    break;
                  }
                  return i.next = 5, Object(c["D"])(t);
                case 5:
                  if (n = i.sent, r = n.data, 200 === r.status) {
                    i.next = 10;
                    break;
                  }
                  return a.$message.error(r.msg), i.abrupt("return");
                case 10:
                  for (u in o = [], l = r.data[0], l) d = l[u], d.list.length && o.push({
                    groupname: d.name
                  }), o = o.concat(d.list);
                  o.length ? e(o) : (h = [{
                    values1: a.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], e(h));
                case 14:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        goHome: function () {
          this.$router.push({
            name: "homePage"
          });
        },
        resize: function () {
          this.screenWidth = document.body.clientWidth;
        },
        handleCommand: function (t) {
          "logout" === t ? this.logout() : "editPerson" === t && this.$router.push({
            name: "EditPerson"
          });
        },
        logout: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["h"])();
                case 2:
                  a = e.sent, t.$router.push({
                    name: "login",
                    params: {
                      islogout: !0
                    }
                  }), 200 !== a.status && t.$message.error(a.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        showPhoneMenu: function () {
          this.isShowPhoneNav = !this.isShowPhoneNav;
        },
        toHome: function () {
          this.$router.push("/").catch(function (t) {
            return t;
          }), (this.menuList || []).forEach(function (t) {
            t.active = !1;
          }), localStorage.setItem("menuList", JSON.stringify(this.menuList)), localStorage.setItem("activeNav", JSON.stringify([])), this.$store.dispatch("addsubMenu", []), localStorage.setItem("showAside", !1), this.$store.dispatch("addshowAside", !0), this.$store.dispatch("addshowAside", !1);
        },
        handleClickMask: function () {
          this.isShowPhoneNav = !1;
        },
        navHandleClick: function (t, e) {
          var a = arguments.length > 2 && void 0 !== arguments[2] && arguments[2],
            i = arguments.length > 3 ? arguments[3] : void 0;
          2041 !== t.id && "plugins" !== t.name ? 1905 !== t.id && 1906 !== t.id && 1907 !== t.id && 1903 !== t.id ? 6 !== t.id && 1897 !== t.id && 1895 !== t.id && 1904 !== t.id && (t.active = !1, (this.menuList || []).forEach(function (e) {
            a && i.id === e.id ? (e.active = !0, t.active = !0) : e.id === t.id ? e.active = !0 : e.active = !1, 6 !== e.id && 1897 !== e.id && 1895 !== e.id && 1904 !== e.id || e.list.forEach(function (t) {
              t.active = !1;
            });
          }), this.menuList.length && localStorage.setItem("menuList", JSON.stringify(this.menuList)), localStorage.setItem("activeNav", JSON.stringify(t.list)), localStorage.setItem("showAside", !0), "page" === e && (this.$store.dispatch("addsubMenu", t.list), this.$store.dispatch("addshowAside", !0)), e && 0 === e.button && (this.$store.dispatch("addsubMenu", t.list), this.$store.dispatch("addshowAside", !0))) : location.href = t.url : location.href = t.url + "?languagesys=" + this.zjmf_lang_type;
        },
        setActiveNav: function () {
          var t = this,
            e = localStorage.getItem("menuList") ? JSON.parse(localStorage.getItem("menuList")) : [];
          this.mapMenu(e), this.subActiveId = "", this.createdActive = "", e.forEach(function (e) {
            e.url.includes(t.$route.path) && 6 !== e.id && 1897 !== e.id ? e.list && (localStorage.setItem("activeNav", JSON.stringify(e.list)), t.createdActive = e.id) : e.list && e.list.forEach(function (a) {
              a.url.includes(t.$route.path) ? e.list && 6 !== e.id && 1897 !== e.id ? (localStorage.setItem("activeNav", JSON.stringify(e.list)), t.createdActive = e.id) : 6 !== e.id && 1897 !== e.id || (localStorage.setItem("activeNav", JSON.stringify(a.list)), t.subActiveId = a.id, t.createdActive = e.id) : a.list && a.list.forEach(function (i) {
                i.url.includes(t.$route.path) && a.list && (localStorage.setItem("activeNav", JSON.stringify(a.list)), t.subActiveId = a.id, t.createdActive = e.id);
              });
            });
          });
        },
        mapMenu: function (t) {
          var e = this;
          t.forEach(function (t) {
            t.list && (t.list.forEach(function (e) {
              t.url = t.url + "," + e.url;
            }), e.mapMenu(t.list));
          });
        },
        countryChange: function (t) {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var i, s, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return localStorage.setItem("zjmf_lang_country_imgUrl", t.country_imgUrl), localStorage.setItem("zjmf_lang_type", t.display_flag), localStorage.setItem("zjmf_lang_file_name", t.file_name), a.next = 5, Object(l["d"])({
                    languagesys: t.display_flag
                  });
                case 5:
                  i = a.sent, s = i.data, 200 == s.status ? (n = e.$route, e.menuList = s.data, JSON.parse(localStorage.getItem("menuList")).map(function (t, a) {
                    e.menuList[a].active = t.active;
                  }), localStorage.setItem("menuList", JSON.stringify(e.menuList)), e.getActiveNav(e.menuList, n.path, e.menuList), location.reload()) : e.$message.error(s.msg);
                case 8:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        getActiveNav: function (t, e, a) {
          var i = this;
          this.$valIsNull(t) || t.map(function (t) {
            t.url == e ? i.getFNav(i.menuList, a.url, i.menuList) : i.getActiveNav(t.list, e, t);
          });
        },
        getFNav: function (t, e, a) {
          var i = this;
          this.$valIsNull(t) || t.map(function (t) {
            t.url == e && void 0 === t.active ? localStorage.setItem("activeNav", JSON.stringify(a.list)) : i.getFNav(t.list, e, t);
          });
        }
      },
      created: function () {
        this.zjmf_lang_type = localStorage.getItem("zjmf_lang_type"), this.langList = JSON.parse(localStorage.getItem("zjmf_cw_lang_obj")), this.setActiveNav(), this.$valIsNull(localStorage.getItem("zjmf_lang_country_imgUrl")) || (this.showCountryImg = localStorage.getItem("zjmf_lang_country_imgUrl")), this.screenWidth < 1620 && "US" == this.zjmf_lang_type && (this.isPhoneNav = !0);
      },
      updated: function () {
        this.$route.path !== this.path && this.isShowPhoneNav && (this.path = this.$route.path, this.isShowPhoneNav = !1), this.path = this.$route.path;
      },
      mounted: function () {
        var t = this;
        setTimeout(function () {
          var e = localStorage.getItem("menuList"),
            a = localStorage.getItem("userInfo");
          t.menuList = "undefined" !== e ? JSON.parse(e) : [], "undefined" !== a && (t.user = t.$store.state.managerInfo || JSON.parse(a));
          var i = localStorage.getItem("common");
          "undefined" !== i && (t.common = t.$store.state.common || JSON.parse(i)), "homePage" === t.$route.name && t.menuList.map(function (e) {
            t.$set(e, "active", !1);
          }), t.menuList.map(function (e) {
            e.active = !1, t.createdActive === e.id && (e.active = !0), 6 !== e.id && 1897 !== e.id || e.list.forEach(function (e) {
              e.active = !1, t.subActiveId === e.id && (e.active = !0);
            });
          });
        }, 200), this.path = this.$route.path, window.addEventListener("resize", this.resize);
      }
    }),
    d = u,
    h = (requireModule("b3ad"), requireModule("750b"), requireModule("2877")),
    f = Object(h["a"])(d, n, r, !1, null, "508dfa90", null),
    m = f.exports,
    p = __adminRender2,
    g = __adminStaticRenderFns2,
    v = (requireModule("841c"), requireModule("c7cd"), requireModule("51bf")),
    _ = requireModule("dd77"),
    b = {
      data: function () {
        return {
          notClearArr: ["cli.groupid", "cli.sale_id", "h.domainstatus", "p.id", "h.nextduedate", "c.sale_id", "h.billingcycle", "p.type", "a.status", "c.id", "i.paid_time", "i.status", "c.sale_id", "i.type", "c.sale_id", "o.create_time"],
          loading: !1,
          obj: {},
          activeNav: "",
          showSelect: -1,
          rules: {},
          pageData: {},
          formData: {
            first: "",
            second: {
              ab_name: "ID",
              name: "cli.id",
              type: 1,
              value: "客户id"
            },
            third: ""
          },
          firstOptions: [],
          secondOptions: [],
          thirdOptions: [],
          menuIconUrls: [{
            url: requireModule("59e3")
          }, {
            url: requireModule("596f")
          }, {
            url: requireModule("952b")
          }, {
            url: requireModule("4580")
          }, {
            url: requireModule("386c")
          }, {
            url: requireModule("105c")
          }],
          license_type: 0
        };
      },
      methods: {
        searchBtnSub: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, i, s, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  if ("" !== t.formData.first && "" !== t.formData.third) {
                    e.next = 3;
                    break;
                  }
                  return t.$message.warning(t.$lang.please_improve_search_criteria), e.abrupt("return");
                case 3:
                  t.formData.second.ab_name = t.formData.second.ab_name || "ID", s = {
                    page: 1,
                    table: t.formData.first,
                    key: t.formData.second.ab_name,
                    value: 3 === t.showSelect ? t.formData.third / 1e3 : t.formData.third,
                    type: t.formData.second.type
                  }, "customfields" === (null === (a = t.formData.second) || void 0 === a ? void 0 : a.fixed) && (s.customfields = [], s.customfields[t.formData.second.ab_name] = s.value), t.$store.commit("searchQuery", s), n = {
                    type: t.formData.first,
                    key: t.formData.second.ab_name,
                    value: 3 === t.showSelect ? t.formData.third / 1e3 : t.formData.third,
                    page: 1,
                    customize: "customfields" === (null === (i = t.formData.second) || void 0 === i ? void 0 : i.fixed) && t.formData.second.ab_name
                  }, t.loading = !0, t.adSearch(s, n);
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        adSearch: function (t, e) {
          var a = this;
          return Object(o["a"])(regeneratorRuntime.mark(function i() {
            var s, n;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  return i.next = 2, Object(_["a"])(a.$qs.stringify(t));
                case 2:
                  s = i.sent, n = s.data, a.loading = !1, a.$store.commit("adSearch", n), a.$store.commit("setAdFlag", !0), "Client" === a.formData.first && 1 === n.list.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.list[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Client" === a.formData.first && a.$router.push({
                    path: "/customer-list",
                    query: e
                  }).catch(function () {}), "Products" === a.formData.first && 1 === n.data.list.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.data.list[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Products" === a.formData.first && a.$router.push({
                    path: "/customer-product",
                    query: e
                  }).catch(function () {}), "Tickets" === a.formData.first && 1 === n.data.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.data[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Tickets" === a.formData.first && a.$router.push({
                    path: "/support-ticket",
                    query: e
                  }).catch(function () {}), "Invoice" === a.formData.first && 1 === n.data.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.data[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Invoice" === a.formData.first && a.$router.push({
                    path: "/bill-management",
                    query: e
                  }).catch(function () {}), "Orders" === a.formData.first && 1 === n.list.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.list[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Orders" === a.formData.first && a.$router.push({
                    path: "/order-list",
                    query: e
                  }).catch(function () {}), a.formData = {
                    first: "Client",
                    second: {
                      name: "cli.id",
                      type: 0,
                      value: "客户id"
                    },
                    third: ""
                  };
                case 13:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        firstChange: function () {
          this.formData.second = "", "Client" === this.formData.first ? this.formData.second = this.pageData.data.Client[0] : "Products" === this.formData.first ? this.formData.second = this.pageData.data.Products[0] : "Tickets" === this.formData.first ? this.formData.second = this.pageData.data.Tickets[0] : "Invoice" === this.formData.first ? this.formData.second = this.pageData.data.Invoice[0] : "Orders" === this.formData.first && (this.formData.second = this.pageData.data.Orders[0]);
        },
        secondChange: function () {
          this.notClearArr.includes(this.formData.second.name) && (this.formData.third = "");
        },
        checkMenu: function (t) {
          var e = 0;
          if (this.menuList.forEach(function (a) {
            a.list ? a.list.forEach(function (a) {
              a.url === t && e++;
            }) : a.url === t && e++;
          }), e) this.activeNav = t, localStorage.setItem("navIndex", this.activeNav);else {
            var a = 0;
            JSON.parse(localStorage.getItem("activeNav")).forEach(function (t) {
              t.list ? t.list.forEach(function (t) {
                t.url === localStorage.getItem("navIndex") && a++;
              }) : t.url === localStorage.getItem("navIndex") && a++;
            }), this.activeNav = a ? localStorage.getItem("navIndex") : this.menuList[0].list ? this.menuList[0].list[0].url : this.menuList[0].url;
          }
        },
        getSearchData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, t.$axios.get("tablelist?request_time=".concat(new Date().getTime(), "&languagesys=").concat(localStorage.getItem("zjmf_lang_type")));
                case 2:
                  a = e.sent, i = a.data, t.firstOptions = i.name, t.pageData = i, t.formData = {
                    first: "Client",
                    second: {
                      ab_name: "ID",
                      name: "cli.id",
                      type: 1,
                      value: "客户id"
                    },
                    third: ""
                  };
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        }
      },
      watch: {
        "formData.first": {
          handler: function (t) {
            switch (t) {
              case "Client":
                this.secondOptions = this.pageData.data.Client;
                break;
              case "Products":
                this.secondOptions = this.pageData.data.Products;
                break;
              case "Tickets":
                this.secondOptions = this.pageData.data.Tickets;
                break;
              case "Invoice":
                this.secondOptions = this.pageData.data.Invoice;
                break;
              case "Orders":
                this.secondOptions = this.pageData.data.Orders;
                break;
              default:
                break;
            }
          },
          immediate: !0,
          deep: !0
        },
        "formData.second.name": {
          handler: function (t) {
            "Tickets" === this.formData.first && "c.id" === t ? (this.thirdOptions = this.pageData.search.Ticket_department, this.showSelect = 5) : "Tickets" === this.formData.first && "d.sale_id" === t ? (this.thirdOptions = this.pageData.search.salelist, this.showSelect = 5) : "Tickets" === this.formData.first && "a.status" === t ? (this.thirdOptions = this.pageData.search.Ticket_status, this.showSelect = 5) : "Orders" === this.formData.first && "o.create_time" === t ? (this.thirdOptions = this.pageData.search.Order_time_type, this.showSelect = 1) : "Orders" === this.formData.first && "c.sale_id" === t ? (this.thirdOptions = this.pageData.search.salelist, this.showSelect = 5) : "Client" === this.formData.first && "cli.groupid" === t ? (this.thirdOptions = this.pageData.search.client_group, this.showSelect = 1) : "Client" === this.formData.first && "cli.sale_id" === t ? (this.thirdOptions = this.pageData.search.salelist, this.showSelect = 1) : "Products" === this.formData.first && "h.nextduedate" === t ? this.showSelect = 3 : "Products" === this.formData.first && "p.id" === t ? (this.showSelect = 4, this.thirdOptions = this.pageData.search.product_list) : "Products" === this.formData.first && "h.billingcycle" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.product_billingcycle) : "Products" === this.formData.first && "h.domainstatus" === t ? (this.showSelect = 1, this.thirdOptions = this.pageData.search.product_domainstatus) : "Products" === this.formData.first && "p.type" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.product_type) : "Products" === this.formData.first && "c.sale_id" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.salelist) : "Invoice" === this.formData.first && "i.status" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.Invoice_status) : "Invoice" === this.formData.first && "i.type" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.invoice_type) : "Invoice" === this.formData.first && "i.paid_time" === t ? this.showSelect = 3 : "Invoice" === this.formData.first && "c.sale_id" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.salelist) : this.showSelect = 2;
          },
          immediate: !0,
          deep: !0
        },
        "$route.path": {
          handler: function (t) {
            var e = this;
            setTimeout(function () {
              e.checkMenu(t);
            }, 0);
          }
        }
      },
      computed: {
        menuList: function () {
          return this.$store.state.subMenu.length ? this.$store.state.subMenu : void 0 !== localStorage.getItem("activeNav") && "undefined" !== localStorage.getItem("activeNav") ? JSON.parse(localStorage.getItem("activeNav")) : [];
        },
        openMenu: function () {
          var t = [];
          if (this.$store.state.subMenu.length) {
            for (var e in this.$store.state.subMenu) t.push(e);
            return t;
          }
          if (void 0 !== localStorage.getItem("activeNav") && "undefined" !== localStorage.getItem("activeNav")) {
            for (var a in JSON.parse(localStorage.getItem("activeNav"))) t.push(a);
            return t;
          }
          return [];
        }
      },
      created: function () {
        var t = this;
        this.getSearchData(), Object(v["c"])().then(function (e) {
          t.license_type = e.data.data.license_type, sessionStorage.setItem("zjmf_cw_license_type", e.data.data.license_type);
        }), this.checkMenu(this.$route.path);
      }
    },
    y = b,
    w = (requireModule("18a3"), Object(h["a"])(y, p, g, !1, null, "e902b874", null)),
    S = w.exports,
    O = {
      metaInfo: {
        title: window.zjmf_cw_lang.cw_system
      },
      components: {
        Top: m,
        Aside: S
      },
      data: function () {
        return {
          screenWidth: document.body.clientWidth,
          showAside: !0,
          noCardPage: !1,
          leftAllShow: !0
        };
      },
      created: function () {},
      mounted: function () {
        var t = this;
        this.screenWidth = document.body.clientWidth, window.onresize = function () {
          return function () {
            t.screenWidth = document.body.clientWidth;
          }();
        };
      },
      computed: {
        listener: function () {
          return this.$store.state.showAside || "true" === localStorage.getItem("showAside");
        },
        routeVal: function () {
          return this.$route.path.split("/").reverse()[1];
        }
      },
      watch: {
        $route: {
          handler: function (t) {
            "homePage" === t.name || "appList" === t.name || "resourcePoolShop" === t.name ? this.leftAllShow = !1 : this.leftAllShow = !0;
            var e = ["homePage", "appStore", "appDetail", "appList", "appInner", "appLeaderboard", "appList", "myApp", "supportTicketDetail", "resourcePoolShop"];
            this.noCardPage = e.includes(t.name);
            var a = ["appStore", "appDetail", "appList", "appInner", "appLeaderboard", "appList", "myApp", "resourcePoolShop"];
            a.includes(this.$route.name) && (this.$store.commit("getshowAside", !1), localStorage.setItem("showAside", !1));
          },
          immediate: !0
        },
        routeVal: {
          handler: function (t) {
            "customer-view" !== t && sessionStorage.removeItem("FLAGINFO");
          }
        }
      }
    },
    k = O,
    x = (requireModule("65e4"), Object(h["a"])(k, i, s, !1, null, "60e995b6", null));
  exports["default"] = x.exports;
}
</script>
