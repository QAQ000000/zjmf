export default function (module, exports, requireModule) {
  const client = requireModule('a27e').a;
  exports.request = async (url, method = 'get', data) => {
    const response = await client({url, method, ...(method === 'get' ? {params: data} : {data}),
      localStatuses: [400, 401, 403, 404, 409, 422]});
    if (Number(response.data.status) !== 200) throw new Error(response.data.msg || '请求失败');
    return response.data.data;
  };
}
