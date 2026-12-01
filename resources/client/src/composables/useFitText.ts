import { onBeforeUnmount, onMounted, watch } from "vue";
import type { Ref } from "vue";

export interface FitTextOptions {
  /** Preferred size, kept whenever the text fits. */
  max?: number;
  /** Hard floor so financial values never become unreadable. */
  min?: number;
}

/**
 * Shrink a single-line value until it fits its own box, never below `min`.
 *
 * Container units only know how wide the column is, not how long the string
 * is, so one fixed `cqw` ratio either wastes space on `128.00` or clips
 * `99,999,999.99`. Measuring the rendered text keeps ordinary amounts at the
 * preferred size and still shows a long one completely.
 */
export function useFitText(
  element: Ref<HTMLElement | null | undefined>,
  options: FitTextOptions = {},
) {
  const max = options.max ?? 26;
  const min = Math.min(options.min ?? 16, max);

  function fit(): void {
    const node = element.value;
    if (!node) return;
    const available = node.clientWidth;
    if (!available) return;
    // Reset first: the previous size must not influence this measurement.
    node.style.fontSize = `${max}px`;
    if (node.scrollWidth > available) {
      // Width is linear in font-size, so the target is a direct ratio; the
      // floor keeps very long values readable and lets them wrap instead.
      const target = Math.max(min, (available / node.scrollWidth) * max);
      node.style.fontSize = `${Math.floor(target * 10) / 10}px`;
    }
    node.dataset.fitted = "1";
  }

  function schedule(): void {
    if (typeof requestAnimationFrame === "function")
      requestAnimationFrame(() => requestAnimationFrame(fit));
    else fit();
  }

  let observer: ResizeObserver | undefined;

  onMounted(() => {
    fit();
    if (typeof ResizeObserver !== "undefined" && element.value) {
      observer = new ResizeObserver(schedule);
      observer.observe(element.value);
    }
    window.addEventListener("resize", schedule);
  });
  // The value arrives after the dashboard resource resolves.
  watch(element, schedule, { flush: "post" });
  onBeforeUnmount(() => {
    observer?.disconnect();
    window.removeEventListener("resize", schedule);
  });

  return { fit };
}
