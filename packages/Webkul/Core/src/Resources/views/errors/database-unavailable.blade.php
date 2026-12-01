{{-- Shown when the database can not be reached: must not use layouts, `core()` or anything else that runs a query. --}}
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">

        <title>Temporarily unavailable</title>

        <style>
            body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #FBF3F1; color: #2A1F1A; font-family: Poppins, system-ui, sans-serif; }
            main { max-width: 480px; padding: 24px; text-align: center; }
            h1 { margin: 0 0 12px; font-size: 28px; }
            p { margin: 0 0 24px; line-height: 1.6; }
            a { display: inline-block; padding: 12px 28px; border-radius: 999px; background: #7A5220; color: #fff; text-decoration: none; }
        </style>
    </head>

    <body>
        <main>
            <h1>We'll be right back</h1>

            <p>The site is temporarily unavailable. Please try again in a minute.</p>

            <a href="">Try again</a>
        </main>
    </body>
</html>
