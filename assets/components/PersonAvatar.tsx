import { useEffect, useState } from "react";
import type { PersonAvatarProps } from "../types/components";

/** The picture of a person. A person without a picture, or with a picture that does not load, gets a placeholder icon. */
export default function PersonAvatar({ img, size = 48 }: PersonAvatarProps) {
    const [failed, setFailed] = useState(false);

    useEffect(() => setFailed(false), [img]);

    if (img && !failed) {
        return <img src={img} alt="" onError={() => setFailed(true)} className="rounded-circle border flex-shrink-0" style={{ width: size, height: size, objectFit: "cover" }} />;
    }
    return <i className="bi bi-person-circle text-body-secondary flex-shrink-0" style={{ fontSize: size, lineHeight: 1 }} aria-hidden="true" />;
}
