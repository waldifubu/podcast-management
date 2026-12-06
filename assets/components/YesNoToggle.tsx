import { ToggleButton, ToggleButtonGroup } from "react-bootstrap";
import type { YesNoToggleProps } from "../types/components";

export default function YesNoToggle({ name, value, onChange }: YesNoToggleProps) {
    return (
        <ToggleButtonGroup
            type="radio"
            name={name}
            value={value ? "yes" : "no"}
            onChange={(selected: string) => onChange(selected === "yes")}
        >
            <ToggleButton id={`${name}-yes`} value="yes" variant="outline-success" size="sm">
                Yes
            </ToggleButton>
            <ToggleButton id={`${name}-no`} value="no" variant="outline-danger" size="sm">
                No
            </ToggleButton>
        </ToggleButtonGroup>
    );
}
