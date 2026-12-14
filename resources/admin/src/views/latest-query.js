// Include inside the view factory. Each owner and channel has independent request state.
const latestQueries = new WeakMap();

function cancelLatestQuery(owner, channel) {
  const queries = latestQueries.get(owner);
  const controller = queries?.get(channel);
  if (!controller) return;
  queries.delete(channel);
  controller.abort();
}

function cancelLatestQueries(owner) {
  const queries = latestQueries.get(owner);
  if (!queries) return;
  for (const channel of queries.keys()) cancelLatestQuery(owner, channel);
}

async function runLatestQuery(owner, channel, request, {success, error, loading}) {
  cancelLatestQuery(owner, channel);
  let queries = latestQueries.get(owner);
  if (!queries) latestQueries.set(owner, queries = new Map());
  const controller = new AbortController();
  queries.set(channel, controller);
  const isCurrent = () => queries.get(channel) === controller;
  loading?.(true);
  try {
    let response;
    try {
      response = await request(controller.signal);
    } catch (cause) {
      if (isCurrent() && !cause?.__CANCEL__ && cause?.name !== 'AbortError' && cause?.code !== 'ERR_CANCELED') {
        return error?.(cause);
      }
      return;
    }
    if (isCurrent()) return success?.(response);
  } finally {
    if (isCurrent()) {
      queries.delete(channel);
      loading?.(false);
    }
  }
}
