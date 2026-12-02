import { peekFlash } from "@/lib/flash";
import { FlashMessage } from "./FlashMessage";

export async function Flash() {
  const f = await peekFlash();
  return f ? <FlashMessage type={f.type} message={f.message} /> : null;
}
