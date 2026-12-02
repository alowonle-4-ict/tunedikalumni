/**
 * Uploaded files: the PHP site stored bare filenames in the database. Until the
 * Blob migration (phase 6) rewrites them to full URLs, map them to /uploads/<folder>/.
 */
export function uploadUrl(folder: string, value: string | null | undefined): string | null {
  if (!value) return null;
  if (/^https?:\/\//.test(value)) return value;
  return `/uploads/${folder}/${encodeURIComponent(value)}`;
}

export function avatarUrl(user: { profilePicture: string | null; firstName: string; lastName: string }): string {
  return (
    uploadUrl("avatars", user.profilePicture) ??
    `https://ui-avatars.com/api/?name=${encodeURIComponent(`${user.firstName} ${user.lastName}`.trim())}&background=1a237e&color=fff&size=128&bold=true`
  );
}
