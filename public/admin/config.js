window.global = window.global || "."
if (!window.directory) {
    const source = document.currentScript?.src || window.location.href
    window.directory = new URL(source).pathname.replace(/\/config\.js$/, "").replace(/^\/+|\/+$/g, "") || "admin"
}
