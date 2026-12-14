  const pendingBillActions = new WeakSet();
  async function confirmBillAction(page, prompt, submit, loading, invoiceId) {
    if (pendingBillActions.has(page)) return;
    const ids = invoiceId === undefined ? [...page.selectedTableDataIds] : [invoiceId];
    if (ids.length === 0) {
      page.$message.warning(page.$lang.select_operate_data);
      return;
    }
    pendingBillActions.add(page);
    try {
      await page.$confirm(page.$lang[prompt], page.$lang.hint, {
        confirmButtonText: page.$lang.confirm,
        cancelButtonText: page.$lang.cancel,
        type: "warning"
      });
      await withBillLoading(page, loading ? [loading] : [], async () => {
        const {data} = await submit({ids});
        if (data.status === 200) {
          page.getData();
          page.$message.success(data.msg);
        } else {
          page.$message.warning(data.msg);
        }
      });
    } catch {
      // Confirmation cancellation and failed requests already have their own handling.
    } finally {
      pendingBillActions.delete(page);
    }
  }
