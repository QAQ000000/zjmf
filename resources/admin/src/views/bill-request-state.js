  const billLoadingCounts = new WeakMap();

  async function withBillLoading(page, fields, request) {
    const counts = billLoadingCounts.get(page) || {};
    billLoadingCounts.set(page, counts);
    for (const field of fields) {
      counts[field] = (counts[field] || 0) + 1;
      page[field] = true;
    }
    try {
      return await request();
    } finally {
      for (const field of fields) {
        if (--counts[field] === 0) page[field] = false;
      }
    }
  }
