/** @type {import('tailwindcss').Config} */
module.exports = {
    content: ["./src/Resources/**/*.blade.php", "./src/Resources/**/*.js"],

    theme: {
        container: {
            center: true,

            screens: {
                "2xl": "1440px",
            },

            // Responsive gutters (32px from md, 48px from xl) live in
            // src/Resources/assets/css/app.css under @layer components.
            padding: {
                DEFAULT: "16px",
            },
        },

        screens: {
            sm: "525px",
            md: "768px",
            lg: "1024px",
            xl: "1240px",
            "2xl": "1440px",
            1180: "1180px",
            1060: "1060px",
            991: "991px",
            868: "868px",
        },

        extend: {
            colors: {
                // LevelUpGirlies brand, taken from the logo (gold on blush).
                // Legacy token names are kept so every Bagisto view picks it up:
                // navyBlue = bronze (buttons, links), lightOrange = blush surface.
                navyBlue: "#7A5220",
                lightOrange: "#FBF3F1",
                ink: "#2A1F1A",
                blush: {
                    50: "#FBF3F1",
                    100: "#F4E1DC",
                    200: "#EBCBC3",
                },
                bronze: {
                    400: "#C99A3C",
                    500: "#A87B2E",
                    600: "#7A5220",
                    700: "#5E3E17",
                },
                darkGreen: '#40994A',
                darkBlue: '#0044F2',
                darkPink: '#F85156',
            },

            fontFamily: {
                poppins: ["Poppins", "sans-serif"],
                dmserif: ["DM Serif Display", "serif"],
            },
        }
    },

    plugins: [],

    safelist: [
        {
            pattern: /icon-/,
        }
    ]
};
