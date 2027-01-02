<html lang="en">
<head>
	<meta charset="utf-8" />
	<meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1" />
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>{{ config('app.name', 'Laravel') }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.0.0/dist/css/bootstrap.min.css" integrity="sha384-Gn5384xqQ1aoWXA+058RXPxPg6fy4IWvTNh0E263XmFcJlSAwiGgFAW/dAiS6JXm" crossorigin="anonymous">
	<link href='https://fonts.googleapis.com/css?family=Lato:300,400|Montserrat:700' rel='stylesheet' type='text/css'>
    <style>
    .bg-color-blue {background-color:#256ab5c4;  padding: 100px 50px;}
    .header-content{ margin-top: -50px; border-top: 10px solid #6cadf2c4 !important; background-color: #FFFFFF; border: 1px solid #ccc; padding: 70px 25px; border-radius: 5px; box-shadow: 0px 2px 10px rgb(46 114 187 / 28%);}
    @media only screen and (max-width: 600px) {
    .header-content{margin-top: -94px;}
    }
    </style>

</head>
<body style="margin: 0px; padding: 0px; background-color: #256ab51f;">
    <div class="bg-color-blue"></div>
    <div class="container">
	<div class="header-content" id="header">
		<h3 class="site-header__title" data-lead-id="site-header-title">This link can't be used</h3>
        <div class="main-content">
            <p>The link is incomplete or has expired (links work for {{ \App\Http\Controllers\JoiningFormController::LINK_DAYS }} days).</p>
            <p>Please ask HR to send you a new link.</p>
        </div>
    </div>
</div>
</body>
</html>
