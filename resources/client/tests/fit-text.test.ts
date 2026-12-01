import { defineComponent, nextTick, ref } from "vue";
import { mount, type VueWrapper } from "@vue/test-utils";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { useFitText } from "@/composables/useFitText";

const frames = new Map<number, FrameRequestCallback>();
let nextFrame = 0;
let wrapper: VueWrapper | undefined;
const observers: Observer[] = [];
class Observer {
  observe = vi.fn();
  disconnect = vi.fn();
  constructor(private callback: ResizeObserverCallback) {
    observers.push(this);
  }
  resize(target: Element, width: number) {
    this.callback(
      [{ target, contentRect: { width } } as ResizeObserverEntry],
      this as unknown as ResizeObserver,
    );
  }
}
function flushFrames() {
  const pending = [...frames.values()];
  frames.clear();
  pending.forEach((callback) => callback(0));
}
function render() {
  const visible = ref(false),
    version = ref(0);
  wrapper = mount(
    defineComponent({
      setup() {
        const element = ref<HTMLElement | null>(null);
        useFitText(element);
        return { element, visible, version };
      },
      template:
        '<strong v-if="visible" :key="version" ref="element">99,999,999.99</strong>',
    }),
  );
  return { visible, version };
}
beforeEach(() => {
  nextFrame = 0;
  frames.clear();
  observers.length = 0;
  vi.stubGlobal("ResizeObserver", Observer);
  vi.stubGlobal("requestAnimationFrame", (callback: FrameRequestCallback) => {
    frames.set(++nextFrame, callback);
    return nextFrame;
  });
  vi.stubGlobal("cancelAnimationFrame", (id: number) => frames.delete(id));
});
afterEach(() => {
  wrapper?.unmount();
  wrapper = undefined;
  vi.unstubAllGlobals();
});

it("observes a node that arrives asynchronously and coalesces width changes", async () => {
  const { visible } = render();
  await nextTick();
  expect(observers).toHaveLength(0);
  visible.value = true;
  await nextTick();
  const node = wrapper!.get("strong").element;
  expect(observers).toHaveLength(1);
  expect(observers[0]!.observe).toHaveBeenCalledWith(node);
  flushFrames();
  observers[0]!.resize(node, 130);
  observers[0]!.resize(node, 140);
  expect(frames.size).toBe(1);
  flushFrames();
  observers[0]!.resize(node, 140);
  expect(frames.size).toBe(0);
});

it("disconnects replaced nodes and ignores their late observer callbacks", async () => {
  const { visible, version } = render();
  visible.value = true;
  await nextTick();
  flushFrames();
  const previous = wrapper!.get("strong").element;
  const oldObserver = observers[0]!;
  oldObserver.resize(previous, 130);
  version.value++;
  await nextTick();
  const current = wrapper!.get("strong").element;
  expect(current).not.toBe(previous);
  expect(oldObserver.disconnect).toHaveBeenCalled();
  expect(observers.at(-1)!.observe).toHaveBeenCalledWith(current);
  flushFrames();
  oldObserver.resize(previous, 200);
  expect(frames.size).toBe(0);
});

it("cancels pending frames and removes resize work when unmounted", async () => {
  const { visible } = render();
  visible.value = true;
  await nextTick();
  const node = wrapper!.get("strong").element;
  expect(frames.size).toBe(1);
  const observer = observers[0]!;
  wrapper!.unmount();
  wrapper = undefined;
  expect(observer.disconnect).toHaveBeenCalled();
  expect(frames.size).toBe(0);
  window.dispatchEvent(new Event("resize"));
  observer.resize(node, 300);
  expect(frames.size).toBe(0);
});
