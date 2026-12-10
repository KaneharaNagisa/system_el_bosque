import { FaSort, FaSortAmountDown, FaSortAmountUp } from "react-icons/fa";

export default function SortIcon({
    direction,
}: {
    direction: "asc" | "desc" | null;
}) {
    if (direction === null)
        return <FaSort className="w-3 h-3 text-gray-400 ml-1" />;
    return direction === "asc" ? (
        <FaSortAmountUp className="w-3 h-3 text-gray-800 ml-1" />
    ) : (
        <FaSortAmountDown className="w-3 h-3 text-gray-800 ml-1" />
    );
}
