import { Badge, OverlayTrigger, Popover } from "react-bootstrap";
import type { InfoTooltipProps } from "../types/components";

/**
 * A small "?" badge that shows an explanation on hover or focus. A blank line in the text starts a new paragraph.
 * It uses a popover instead of a tooltip, because some help texts are several paragraphs long.
 */
export default function InfoTooltip({ id, text }: InfoTooltipProps) {
    const paragraphs = text.split("\n\n");

    return (
        <OverlayTrigger
            placement="auto"
            trigger={["hover", "focus"]}
            overlay={
                <Popover id={id}>
                    <Popover.Body className="small">
                        {paragraphs.map((paragraph, index) => (
                            <p key={index} className={index === paragraphs.length - 1 ? "mb-0" : "mb-2"}>
                                {paragraph}
                            </p>
                        ))}
                    </Popover.Body>
                </Popover>
            }
        >
            <Badge pill bg="secondary" className="ms-1" role="button" tabIndex={0} aria-label="More information">
                ?
            </Badge>
        </OverlayTrigger>
    );
}
