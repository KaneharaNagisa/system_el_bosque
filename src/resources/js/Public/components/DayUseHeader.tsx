import { useEffect, useState } from "react";
import logo1Src from "../assets/logo1.png";
import logo4_1Src from "../assets/logo4-1.png";
import { Link } from "../router";

export function DayUseHeader({
    scrollToTop = false,
    buttonTo,
    buttonLabel,
}: {
    scrollToTop?: boolean;
    buttonTo: string;
    buttonLabel: string;
}) {
    const [scrolled, setScrolled] = useState(false);

    useEffect(() => {
        const handleScroll = () => setScrolled(window.scrollY > 20);
        window.addEventListener("scroll", handleScroll);
        return () => window.removeEventListener("scroll", handleScroll);
    }, []);

    return (
        <header className="dayuse-header">
            {scrollToTop ? (
                <a href="#top" className="dayuse-logo">
                    <img
                        src={scrolled ? logo4_1Src : logo1Src}
                        alt="貸別荘エルボスケ"
                        className={
                            scrolled
                                ? "dayuse-logo-image dayuse-logo-image-scrolled"
                                : "dayuse-logo-image"
                        }
                    />
                </a>
            ) : (
                <Link to="/dayuse" className="dayuse-logo">
                    <img
                        src={scrolled ? logo4_1Src : logo1Src}
                        alt="貸別荘エルボスケ"
                        className={
                            scrolled
                                ? "dayuse-logo-image dayuse-logo-image-scrolled"
                                : "dayuse-logo-image"
                        }
                    />
                </Link>
            )}
            <Link to={buttonTo} className="dayuse-header-button">
                {buttonLabel}
            </Link>
        </header>
    );
}
