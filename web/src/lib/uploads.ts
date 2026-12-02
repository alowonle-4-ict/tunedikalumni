/**
 * URL for a stored upload value (see lib/storage.ts for the formats):
 * full URLs are used as-is, private/local files go through the /files route,
 * and bare PHP-era filenames map to /uploads/<folder>/ until the phase 6 migration.
 */
export function uploadUrl(folder: string, value: string | null | undefined): string | null {
  if (!value) return null;
  if (/^https?:\/\//.test(value)) return value;
  if (value.startsWith("blob:") || value.startsWith("local:")) {
    return `/files/${value.slice(value.indexOf(":") + 1).split("/").map(encodeURIComponent).join("/")}`;
  }
  return `/uploads/${folder}/${encodeURIComponent(value)}`;
}

export function avatarUrl(user: { profilePicture: string | null; firstName: string; lastName: string }, bg = "1a237e"): string {
  return (
    uploadUrl("avatars", user.profilePicture) ??
    `https://ui-avatars.com/api/?name=${encodeURIComponent(`${user.firstName} ${user.lastName}`.trim())}&background=${bg}&color=fff&size=128&bold=true`
  );
}
