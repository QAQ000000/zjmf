import { onBeforeUnmount, onMounted, ref } from "vue";
import { errorMessage, request } from "@/api/http";

export interface AuthMethod {
  captcha?: number;
  code?: number;
}
export interface CountryCode {
  phone_code: string;
  link?: string;
  name?: string;
}
export interface RegistrationField {
  id: number | string;
  fieldname: string;
  fieldtype?: string;
  fieldoptions?: string | string[];
  description?: string;
  required?: number | string;
  value?: string;
}
export interface SystemField {
  name: string;
  name_zh?: string;
  title?: string;
  require?: number | string;
  show?: number | string;
}
export interface AuthOptions {
  login_email?: AuthMethod;
  login_id?: AuthMethod;
  login_phone?: AuthMethod;
  login_phone_captcha?: AuthMethod;
  register_email?: AuthMethod;
  register_phone?: AuthMethod;
  pwreset_email?: AuthMethod;
  pwreset_phone?: AuthMethod;
  sms_country?: CountryCode[];
  custom_fields?: RegistrationField[];
  system_fields?: SystemField[];
  sale?: { id: number; user_nickname: string }[];
  Oauth?: {
    name: string;
    dirName: string;
    url?: string;
    available?: boolean;
    img?: string;
  }[];
}
export function useAuthOptions(page: "login" | "register" | "pwreset") {
  const options = ref<AuthOptions>({});
  const loading = ref(true);
  const error = ref("");
  const controller = new AbortController();
  async function load() {
    loading.value = true;
    error.value = "";
    try {
      const result = await request<AuthOptions>(`/${page}`, {
        signal: controller.signal,
      });
      options.value = result.data ?? {};
    } catch (failure) {
      if (!controller.signal.aborted) error.value = errorMessage(failure);
    } finally {
      loading.value = false;
    }
  }
  onMounted(load);
  onBeforeUnmount(() => controller.abort());
  return { options, loading, error, reload: load };
}
export function useVerificationCode() {
  const sending = ref(false);
  const cooldown = ref(0);
  const error = ref("");
  const sent = ref("");
  let timer: ReturnType<typeof setInterval> | undefined;
  async function send(
    action: string,
    type: string,
    account: string,
    phoneCode: string,
    captcha = "",
    idtoken = "",
  ) {
    if (sending.value || cooldown.value > 0) return;
    if (!account.trim()) {
      error.value = "请先填写接收验证码的邮箱或手机号码";
      return;
    }
    sending.value = true;
    error.value = "";
    sent.value = "";
    try {
      await request("/code", {
        method: "POST",
        body: {
          action,
          type,
          account: account.trim(),
          phone_code: phoneCode.replace(/^\+/, ""),
          captcha,
          idtoken,
        },
      });
      sent.value = "验证码已发送，请注意查收";
      cooldown.value = 60;
      if (timer) clearInterval(timer);
      timer = setInterval(() => {
        cooldown.value--;
        if (cooldown.value <= 0) {
          clearInterval(timer);
          timer = undefined;
        }
      }, 1000);
    } catch (failure) {
      error.value = errorMessage(failure);
    } finally {
      sending.value = false;
    }
  }
  onBeforeUnmount(() => {
    if (timer) clearInterval(timer);
  });
  return { sending, cooldown, error, sent, send };
}
