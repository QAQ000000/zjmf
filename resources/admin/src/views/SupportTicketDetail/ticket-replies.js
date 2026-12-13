        onReplyEditorReady: function (t) {},
        onReplyEditorBlur: function () {},
        onReplyEditorFocus: function () {},
        onReplyEditorChange: function () {},
        replyHandleClick: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r, n, i, o;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  a = Object(s["a"])(t.$refs.attachment.uploadFiles), e.prev = 1, a.s();
                case 3:
                  if ((r = a.n()).done) {
                    e.next = 9;
                    break;
                  }
                  if (n = r.value, "success" == n.status) {
                    e.next = 7;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(t.$lang.delete_attachment_submitting));
                case 7:
                  e.next = 3;
                  break;
                case 9:
                  e.next = 14;
                  break;
                case 11:
                  e.prev = 11, e.t0 = e["catch"](1), a.e(e.t0);
                case 14:
                  return e.prev = 14, a.f(), e.finish(14);
                case 17:
                  return t.btnLoading = !0, e.next = 20, Object(l["q"])({
                    id: t.id,
                    content: t.replyContent,
                    attachment: t.attachmentfileList
                  });
                case 20:
                  i = e.sent, o = i.data, 200 === o.status ? (t.getTicketDetail(), t.replyContent = "", t.$message.success(o.msg), t.$refs.attachment.clearFiles(), t.attachmentfileList = [], t.$router.go(-1)) : t.$message.error(o.msg), t.btnLoading = !1;
                case 24:
                case "end":
                  return e.stop();
              }
            }, e, null, [[1, 11, 14, 17]]);
          }))();
        },
        replyAndCloseHandleClick: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r, n, i, o;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  a = Object(s["a"])(t.$refs.attachment.uploadFiles), e.prev = 1, a.s();
                case 3:
                  if ((r = a.n()).done) {
                    e.next = 9;
                    break;
                  }
                  if (n = r.value, "success" == n.status) {
                    e.next = 7;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(t.$lang.delete_attachment_submitting));
                case 7:
                  e.next = 3;
                  break;
                case 9:
                  e.next = 14;
                  break;
                case 11:
                  e.prev = 11, e.t0 = e["catch"](1), a.e(e.t0);
                case 14:
                  return e.prev = 14, a.f(), e.finish(14);
                case 17:
                  return t.racBtnLoding = !0, e.next = 20, Object(l["q"])({
                    id: t.id,
                    content: t.replyContent,
                    attachment: t.attachmentfileList
                  });
                case 20:
                  i = e.sent, o = i.data, 200 === o.status ? t.closeTicketHandler() : (t.$message.error(o.msg), t.racBtnLoding = !1);
                case 23:
                case "end":
                  return e.stop();
              }
            }, e, null, [[1, 11, 14, 17]]);
          }))();
        },
        closeTicketHandler: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["c"])({
                    id: [t.id]
                  });
                case 2:
                  a = e.sent, r = a.data, 200 === r.status ? t.$router.go(-1) : t.$message.warning(r.msg), t.racBtnLoding = !1;
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
