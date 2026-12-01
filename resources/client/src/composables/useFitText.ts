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
  let observer: ResizeObserver | undefined;
  let frame: number | undefined;
  let disposed = false;

  function fit(): void {
    const node = element.value;
    if (disposed || !node) return;
    const available = node.clientWidth;
    if (!available) return;
    // Measure the preferred size without resetting the live value during a
    // container-query layout pass: that can expose stale scroll/text widths.
    const style = getComputedStyle(node);
    const measurement = document.createElement("span");
    measurement.textContent = node.textContent;
    measurement.setAttribute("aria-hidden", "true");
    Object.assign(measurement.style, {
      position: "fixed",
      visibility: "hidden",
      whiteSpace: "pre",
      fontFamily: style.fontFamily,
      fontWeight: style.fontWeight,
      fontStyle: style.fontStyle,
      fontStretch: style.fontStretch,
      fontSize: `${max}px`,
      letterSpacing: style.letterSpacing,
      fontVariantNumeric: style.fontVariantNumeric,
    });
    document.body.append(measurement);
    const textWidth = measurement.getBoundingClientRect().width;
    measurement.remove();
    let size = max;
    if (textWidth > available) {
      // Width is linear in font-size, so the target is a direct ratio; the
      // floor keeps very long values readable and lets them wrap instead.
      const target = Math.max(min, (available / textWidth) * max);
      size = Math.floor(target * 10) / 10;
    }
    node.style.fontSize = `${size}px`;
    node.style.whiteSpace =
      (textWidth * size) / max > available ? "normal" : "nowrap";
    node.dataset.fitted = "1";
  }

  function cancel(): void {
    if (frame !== undefined) cancelAnimationFrame(frame);
    frame = undefined;
  }

  function schedule(): void {
    if (disposed || !element.value || frame !== undefined) return;
    element.value.dataset.fitted = "0";
    if (typeof requestAnimationFrame === "function") {
      frame = requestAnimationFrame(() => {
        frame = undefined;
        fit();
      });
    } else fit();
  }

  onMounted(() => window.addEventListener("resize", schedule));
  // The value arrives after the dashboard resource resolves. Follow the actual
  // node, including replacements after a reload, rather than only mounting once.
  watch(
    element,
    (node) => {
      cancel();
      observer?.disconnect();
      observer = undefined;
      if (!node || disposed) return;
      if (typeof ResizeObserver !== "undefined") {
        let width: number | undefined;
        observer = new ResizeObserver((entries) => {
          if (disposed || element.value !== node) return;
          const entry = entries.find((entry) => entry.target === node);
          // Wrapping changes height; only width changes require a new fit.
          if (entry && entry.contentRect.width !== width) {
            width = entry.contentRect.width;
            schedule();
          }
        });
        observer.observe(node);
      }
      schedule();
    },
    { immediate: true, flush: "post" },
  );
  onBeforeUnmount(() => {
    disposed = true;
    cancel();
    observer?.disconnect();
    window.removeEventListener("resize", schedule);
  });

  return { fit };
}
