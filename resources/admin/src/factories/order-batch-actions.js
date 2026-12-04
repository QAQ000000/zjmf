export default function (module, exports) {
  exports.confirmOrderAction = function (page, messageKey, loadingKey, request) {
    if (page.selectedTableDataIds.length === 0) {
      page.$message.warning(page.$lang.select_operate_data);
      return;
    }

    page.$confirm(page.$lang[messageKey], page.$lang.hint, {
      confirmButtonText: page.$lang.confirm,
      cancelButtonText: page.$lang.cancel,
      type: "warning"
    }).then(async () => {
      page[loadingKey] = true;
      const { data } = await request({ ids: page.selectedTableDataIds });
      if (data.status === 200) {
        page.getData();
        page.$message.success(data.msg);
      } else {
        page.$message.warning(data.msg);
      }
      page[loadingKey] = false;
    }).catch(() => {});
  };
}
