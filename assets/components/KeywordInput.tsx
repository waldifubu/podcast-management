import { SEPARATORS, WithContext as ReactTags, type Tag } from "react-tag-input";
import type { KeywordInputProps } from "../types/components";
import "./KeywordInput.css";

const toTag = (keyword: string): Tag => ({ id: keyword, text: keyword, className: "" });

/**
 * A tag input for keywords, based on react-tag-input. Enter or a comma adds a keyword.
 * Tags can be reordered by drag and drop. The styles in KeywordInput.css follow the old project.
 */
export default function KeywordInput({ id, keywords, onChange, isInvalid = false }: KeywordInputProps) {
    const handleAddition = (tag: Tag) => {
        const keyword = tag.text.trim();
        if (keyword !== "" && !keywords.includes(keyword)) {
            onChange([...keywords, keyword]);
        }
    };

    const handleDelete = (index: number) => {
        onChange(keywords.filter((_keyword, i) => i !== index));
    };

    const handleDrag = (tag: Tag, currentPosition: number, newPosition: number) => {
        const reordered = keywords.filter((_keyword, i) => i !== currentPosition);
        reordered.splice(newPosition, 0, tag.text);
        onChange(reordered);
    };

    return (
        <div className={`keyword-input${isInvalid ? " is-invalid" : ""}`}>
            <ReactTags
                id={id}
                tags={keywords.map(toTag)}
                separators={[SEPARATORS.ENTER, SEPARATORS.COMMA]}
                handleAddition={handleAddition}
                handleDelete={handleDelete}
                handleDrag={handleDrag}
                inputFieldPosition="bottom"
                placeholder="Add a keyword and press Enter"
                allowAdditionFromPaste
                clearAll={keywords.length > 0}
                onClearAll={() => onChange([])}
            />
        </div>
    );
}
