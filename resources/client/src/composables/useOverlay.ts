import { readonly, ref, shallowRef } from "vue";

export type OverlayTone = "primary" | "warning" | "danger";
export interface ConfirmOptions {
  title: string;
  message: string;
  detail?: string;
  confirmLabel?: string;
  cancelLabel?: string;
  tone?: OverlayTone;
}
interface Confirmation extends ConfirmOptions {
  resolve: (accepted: boolean) => void;
}
export interface ToastMessage {
  id: number;
  message: string;
  tone: "success" | "error" | "info";
}
interface DialogLayer {
  id: string;
  element: HTMLElement;
  close: () => void;
  canClose: () => boolean;
  canEscape: () => boolean;
  initialFocus?: string;
  previousFocus: HTMLElement | null;
}

const confirmation = shallowRef<Confirmation | null>(null);
const notifications = ref<ToastMessage[]>([]);
const layers = shallowRef<DialogLayer[]>([]);
const timers = new Map<number, ReturnType<typeof setTimeout>>();
const background = new Map<
  HTMLElement,
  { inert: boolean; ariaHidden: string | null }
>();
let toastId = 0;
let bodyStyle: { overflow: string; paddingRight: string } | undefined;

/** One browser-style decision at a time; a second click never creates a second mutation. */
export function confirmAction(options: ConfirmOptions): Promise<boolean> {
  if (confirmation.value) return Promise.resolve(false);
  return new Promise((resolve) => {
    confirmation.value = {
      tone: "primary",
      confirmLabel: "确定",
      cancelLabel: "取消",
      ...options,
      resolve,
    };
  });
}
export function settleConfirmation(accepted: boolean): void {
  const current = confirmation.value;
  confirmation.value = null;
  current?.resolve(accepted);
}
export function dismissToast(id: number): void {
  clearTimeout(timers.get(id));
  timers.delete(id);
  notifications.value = notifications.value.filter((item) => item.id !== id);
}
function notify(
  message: string,
  tone: ToastMessage["tone"],
  duration = tone === "error" ? 7000 : 4500,
): number {
  const existing = notifications.value.find(
    (item) => item.message === message && item.tone === tone,
  );
  if (existing) return existing.id;
  if (notifications.value.length >= 5) dismissToast(notifications.value[0]!.id);
  const id = ++toastId;
  notifications.value.push({ id, message, tone });
  timers.set(
    id,
    setTimeout(() => dismissToast(id), duration),
  );
  return id;
}
export const toast = {
  success: (message: string, duration?: number) =>
    notify(message, "success", duration),
  error: (message: string, duration?: number) =>
    notify(message, "error", duration),
  info: (message: string, duration?: number) =>
    notify(message, "info", duration),
  dismiss: dismissToast,
};
export function clearNotifications(): void {
  for (const timer of timers.values()) clearTimeout(timer);
  timers.clear();
  notifications.value = [];
}
export function disposeOverlays(): void {
  settleConfirmation(false);
  clearNotifications();
}
export function useOverlay() {
  return {
    confirmation: readonly(confirmation),
    notifications: readonly(notifications),
    layers: readonly(layers),
  };
}

function top(): DialogLayer | undefined {
  return layers.value.at(-1);
}
function focusable(layer: DialogLayer): HTMLElement[] {
  return [
    ...layer.element.querySelectorAll<HTMLElement>(
      "button, a[href], input, select, textarea, [tabindex]",
    ),
  ].filter(
    (element) =>
      !element.matches(":disabled") &&
      element.tabIndex >= 0 &&
      !element.closest("[hidden], [inert]") &&
      getComputedStyle(element).display !== "none" &&
      getComputedStyle(element).visibility !== "hidden",
  );
}
function focusLayer(layer: DialogLayer): void {
  const preferred = layer.initialFocus
    ? layer.element.querySelector<HTMLElement>(layer.initialFocus)
    : null;
  (preferred && !preferred.matches(":disabled")
    ? preferred
    : (focusable(layer)[0] ??
      layer.element.querySelector<HTMLElement>(
        '[role="dialog"], [role="alertdialog"]',
      ))
  )?.focus();
}
function updateBackground(): void {
  const active = top();
  for (const [element, original] of background) {
    element.inert = original.inert;
    element.toggleAttribute("inert", original.inert);
    if (original.ariaHidden === null) element.removeAttribute("aria-hidden");
    else element.setAttribute("aria-hidden", original.ariaHidden);
    if (!element.isConnected) background.delete(element);
  }
  if (!active) {
    background.clear();
    if (bodyStyle) {
      document.body.style.overflow = bodyStyle.overflow;
      document.body.style.paddingRight = bodyStyle.paddingRight;
      bodyStyle = undefined;
    }
    return;
  }
  if (!bodyStyle) {
    bodyStyle = {
      overflow: document.body.style.overflow,
      paddingRight: document.body.style.paddingRight,
    };
    const width = document.documentElement.clientWidth;
    const scrollbar = width > 0 ? window.innerWidth - width : 0;
    if (scrollbar > 0)
      document.body.style.paddingRight = `${(parseFloat(getComputedStyle(document.body).paddingRight) || 0) + scrollbar}px`;
    document.body.style.overflow = "hidden";
  }
  for (const child of document.body.children) {
    if (
      !(child instanceof HTMLElement) ||
      child === active.element ||
      child.hasAttribute("data-ui-toast-root") ||
      ["SCRIPT", "STYLE"].includes(child.tagName)
    )
      continue;
    if (!background.has(child))
      background.set(child, {
        inert: child.hasAttribute("inert"),
        ariaHidden: child.getAttribute("aria-hidden"),
      });
    child.inert = true;
    child.setAttribute("inert", "");
    child.setAttribute("aria-hidden", "true");
  }
}
function keyboard(event: KeyboardEvent): void {
  const layer = top();
  if (!layer) return;
  if (event.key === "Escape") {
    event.preventDefault();
    event.stopImmediatePropagation();
    if (layer.canEscape() && layer.canClose()) layer.close();
  } else if (event.key === "Tab") {
    const items = focusable(layer),
      first = items[0],
      last = items.at(-1);
    if (!first) {
      event.preventDefault();
      focusLayer(layer);
      return;
    }
    if (
      (event.shiftKey &&
        (document.activeElement === first ||
          !layer.element.contains(document.activeElement))) ||
      (!event.shiftKey &&
        (document.activeElement === last ||
          !layer.element.contains(document.activeElement)))
    ) {
      event.preventDefault();
      (event.shiftKey ? last : first)?.focus();
    }
  }
}
function retainFocus(event: FocusEvent): void {
  const layer = top();
  if (
    layer &&
    event.target instanceof Node &&
    !layer.element.contains(event.target)
  )
    focusLayer(layer);
}
export function registerDialog(
  entry: Omit<DialogLayer, "previousFocus">,
): () => void {
  const layer = {
    ...entry,
    previousFocus:
      document.activeElement instanceof HTMLElement
        ? document.activeElement
        : null,
  };
  if (!layers.value.length) {
    document.addEventListener("keydown", keyboard, true);
    document.addEventListener("focusin", retainFocus, true);
  }
  layers.value = [...layers.value, layer];
  updateBackground();
  focusLayer(layer);
  return () => {
    const wasTop = top()?.id === layer.id;
    layers.value = layers.value.filter((item) => item.id !== layer.id);
    updateBackground();
    if (!layers.value.length) {
      document.removeEventListener("keydown", keyboard, true);
      document.removeEventListener("focusin", retainFocus, true);
    }
    if (wasTop)
      queueMicrotask(() => {
        if (
          layer.previousFocus?.isConnected &&
          !layer.previousFocus.closest("[inert]")
        )
          layer.previousFocus.focus();
        else if (top()) focusLayer(top()!);
      });
  };
}
