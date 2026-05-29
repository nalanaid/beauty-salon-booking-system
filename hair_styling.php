<?php
session_start();
require_once 'db.php';
require_once 'image_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

if (($_SESSION['role'] ?? 'customer') !== 'customer') {
    header("Location: dashboard.php");
    exit;
}

$booking_message = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['service_item_id'], $_POST['appointment_date'], $_POST['appointment_time'])) {
    $item_id = $_POST['service_item_id'];
    $date = $_POST['appointment_date'];
    $time = $_POST['appointment_time'];
    $end_time = $_POST['appointment_time_end'] ?? null;
    $user_id = $_SESSION['user_id'];
    
    $stmt = $pdo->prepare("INSERT INTO appointments (user_id, service_item_id, appointment_date, appointment_time, appointment_time_end) VALUES (?, ?, ?, ?, ?)");
    if ($stmt->execute([$user_id, $item_id, $date, $time, $end_time])) {
        $booking_message = "<div class='alert alert-success' style='max-width:1100px; margin: 0 auto 20px auto;'>Appointment booked successfully!</div>";
    } else {
        $booking_message = "<div class='alert alert-error' style='max-width:1100px; margin: 0 auto 20px auto;'>Failed to book appointment.</div>";
    }
}

// Fetch subcategories
$stmt = $pdo->prepare("
    SELECT ss.id, ss.name, ss.image_path 
    FROM sub_services ss
    JOIN services s ON ss.service_id = s.id
    WHERE s.name = 'Hair Styling'
");
$stmt->execute();
$sub_services = $stmt->fetchAll();

// Fetch nested items
$stmt = $pdo->prepare("
    SELECT si.id as item_id, si.sub_service_id, si.name, si.description, si.price, si.price_max, si.duration_minutes, si.image_path, ss.name as sub_service_name
    FROM service_items si
    JOIN sub_services ss ON si.sub_service_id = ss.id
");
$stmt->execute();
$nested_items_raw = $stmt->fetchAll();

$nested_items = [];
foreach ($nested_items_raw as $row) {
    if (!isset($nested_items[$row['sub_service_id']])) {
        $nested_items[$row['sub_service_id']] = [
            'sub_service_name' => $row['sub_service_name'],
            'items' => []
        ];
    }
    $nested_items[$row['sub_service_id']]['items'][] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hair Styling - LUMIÈRE STUDIO</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime('assets/css/style.css'); ?>">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .hero-banner-small {
            position: relative;
            height: 170px;
            background: url('assets/images/banner%20image.png') center/cover no-repeat;
            background-attachment: fixed;
            display: flex;
            flex-direction: column;
        }
        .hero-banner-small::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.3);
        }
        
        .main-container {
            background-color: #d1cbc7;
            padding: 40px 8%;
            min-height: 60vh;
        }

        .choice-banner {
            background-color: #554e49;
            border-radius: 12px;
            padding: 20px 30px;
            display: flex;
            align-items: center;
            gap: 20px;
            margin: 0 auto 50px auto;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            max-width: 1100px;
        }

        .back-circle {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background-color: #e0d9d5;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            color: #554e49;
            font-size: 24px;
            transition: background 0.3s;
            flex-shrink: 0;
        }

        .back-circle:hover {
            background-color: #fff;
        }

        .choice-text {
            display: flex;
            flex-direction: column;
        }

        .choice-text h3 {
            color: #fff;
            font-size: 18px;
            font-weight: 500;
            margin-bottom: 5px;
        }

        .choice-text p {
            color: #dfdfdf;
            font-size: 14px;
        }

        .search-container {
            margin-left: auto;
            position: relative;
            width: 100%;
            max-width: 350px;
        }

        .search-container input {
            width: 100%;
            padding: 12px 20px;
            padding-right: 40px;
            border-radius: 25px;
            border: none;
            background-color: #e0d9d5;
            color: #4a4440;
            font-family: inherit;
            outline: none;
            font-size: 14px;
        }
        
        .search-container input::placeholder {
            color: #7a7470;
        }

        .search-container i {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #8a8480;
        }

        .sub-services-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 30px;
            justify-content: center;
            max-width: 1100px;
            margin: 0 auto;
        }

        .sub-card {
            background: #e0d9d5;
            border-radius: 12px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
            border: 1px solid rgba(0, 0, 0, 0.15);
            text-decoration: none;
            color: inherit;
            transition: transform 0.3s ease;
            height: 100%;
        }

        .sub-card:hover {
            transform: translateY(-5px);
        }

        .sub-card img {
            width: 100%;
            height: 250px;
            object-fit: cover;
            filter: brightness(0.65) contrast(0.75) saturate(0.5);
            transition: filter 0.3s ease;
        }

        .sub-card:hover img {
            filter: brightness(0.75) contrast(0.85) saturate(0.6);
        }

        .sub-card-label {
            padding: 25px 15px;
            text-align: center;
            font-size: 18px;
            font-weight: 600;
            color: #4a4440;
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* Expanded Section Styles */
        .expanded-section {
            max-width: 1100px;
            margin: 0 auto;
            text-align: left;
            
            /* Animation properties */
            max-height: 0;
            opacity: 0;
            overflow: hidden;
            visibility: hidden;
            transition: max-height 0.6s ease-in-out, opacity 0.5s ease-in-out, margin 0.6s ease-in-out, visibility 0.6s;
        }

        .expanded-section.active {
            max-height: 1500px;
            opacity: 1;
            margin-top: 50px;
            visibility: visible;
        }
        
        .expanded-header h2 {
            font-family: var(--font-heading);
            font-size: 32px;
            color: #4a4440;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .expanded-header .price-note {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            color: #a08c7a;
            background: #fdf6f0;
            border: 1px solid #e8d8cc;
            border-radius: 6px;
            padding: 6px 12px;
            margin-top: -16px;
            margin-bottom: 24px;
        }
        .expanded-header p {
            color: #7a7470;
            font-size: 14px;
            margin-bottom: 30px;
        }
        
        .item-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 30px;
            justify-content: center;
        }
        
        .item-card {
            background: #fff;
            border-radius: 12px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.08);
            border: 1px solid rgba(0, 0, 0, 0.1);
            cursor: pointer;
            transition: transform 0.3s ease;
        }
        
        .item-card:hover {
            transform: translateY(-5px);
        }
        
        .item-card img {
            width: 100%;
            height: 250px;
            object-fit: cover;
            filter: brightness(0.8) contrast(0.9) saturate(0.8);
            transition: filter 0.3s ease;
        }
        
        .item-card:hover img {
            filter: brightness(0.9) contrast(1) saturate(0.9);
        }

        .item-info {
            padding: 25px 20px;
            text-align: center;
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        
        .item-info h4 {
            font-size: 17px;
            font-weight: 600;
            color: #4a4440;
            margin-bottom: 8px;
        }
        
        .item-meta {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin-bottom: 10px;
        }

        .item-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 12px;
            font-weight: 500;
            padding: 4px 10px;
            border-radius: 20px;
        }

        .item-badge.price {
            background: #eeebe8;
            color: #6a6460;
        }

        .item-badge.duration {
            background: #eeebe8;
            color: #6a6460;
        }
        
        .item-info p {
            font-size: 11px;
            color: #5a5450;
            line-height: 1.5;
        }

        /* Booking Section Styles */
        .booking-section {
            max-width: 1100px;
            margin: 0 auto;
            text-align: left;
            max-height: 0;
            opacity: 0;
            overflow: hidden;
            visibility: hidden;
            transition: max-height 0.6s ease-in-out, opacity 0.5s ease-in-out, margin 0.6s ease-in-out, visibility 0.6s;
        }

        .booking-section.active {
            max-height: 1200px;
            opacity: 1;
            margin-top: 50px;
            margin-bottom: 50px;
            visibility: visible;
        }

        .booking-header h2 {
            font-family: var(--font-heading);
            font-size: 32px;
            color: #4a4440;
            margin-bottom: 5px;
            font-weight: 600;
        }

        .booking-header p {
            color: #7a7470;
            font-size: 14px;
            margin-bottom: 30px;
        }

        .booking-content {
            display: flex;
            gap: 50px;
            align-items: flex-start;
        }

        .calendar-card {
            flex: 1;
            background: #fff;
            border-radius: 12px;
            padding: 30px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
            border: 1px solid rgba(0,0,0,0.1);
        }

        .calendar-header {
            display: flex;
            justify-content: space-between;
            font-weight: 600;
            color: #4a4440;
            margin-bottom: 20px;
            align-items: center;
        }

        .cal-nav button {
            background: none;
            border: none;
            cursor: pointer;
            color: #7a7470;
            margin-left: 10px;
            font-size: 16px;
        }

        .calendar-grid-header, .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            text-align: center;
            gap: 10px;
        }

        .calendar-grid-header {
            color: #888;
            font-size: 14px;
            margin-bottom: 10px;
        }

        .cal-day {
            padding: 10px 0;
            cursor: pointer;
            border-radius: 20px;
            font-size: 14px;
            color: #4a4440;
            transition: background 0.3s;
        }

        .cal-day:hover {
            background: #f0f0f0;
        }

        .cal-day.selected {
            background: #736b66; 
            color: #fff;
        }

        .time-selection {
            flex: 0 0 300px;
            display: flex;
            flex-direction: column;
            gap: 30px;
        }

        .time-input-group label {
            display: block;
            color: #7a7470;
            margin-bottom: 10px;
            font-size: 14px;
        }

        .time-pill {
            width: 100%;
            padding: 15px 20px;
            border-radius: 30px;
            border: none;
            background: #fff;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
            color: #4a4440;
            outline: none;
            font-family: inherit;
        }

        .booking-actions {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-top: 50px;
        }

        .btn-cancel {
            padding: 15px 50px;
            border-radius: 30px;
            border: none;
            background: #736b66; 
            color: #fff;
            cursor: pointer;
            font-weight: 500;
            font-family: inherit;
            transition: opacity 0.3s;
        }

        .btn-book {
            padding: 15px 50px;
            border-radius: 30px;
            border: none;
            background: #fff; 
            color: #4a4440;
            cursor: pointer;
            font-weight: 600;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
            font-family: inherit;
            transition: background 0.3s;
        }

        .btn-cancel:hover { opacity: 0.8; }
        .btn-book:hover { background: #f9f9f9; }

        @media (max-width: 1200px) {
            .sub-services-grid, .item-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .choice-banner {
                flex-direction: column;
                align-items: flex-start;
                text-align: center;
            }
            .search-container {
                margin-left: 0;
            }
            .sub-services-grid, .item-grid {
                grid-template-columns: 1fr;
            }
            .back-circle {
                align-self: flex-start;
            }
            .booking-content { flex-direction: column; }
            .time-selection { flex: none; width: 100%; }
        }
    </style>
</head>
<body style="background-color: #3e3833;">

    <div class="hero-banner-small">
        <header>
            <div class="logo">
                <a href="dashboard.php">
                    <img src="assets/images/logo.png" alt="Lumière Studio">
                </a>
            </div>
            <nav>
                <ul class="nav-links">
                    <li><a href="dashboard.php">Home</a></li>
                    <li><a href="dashboard.php#home-section">About</a></li>
                    <li><a href="dashboard.php#services-section" style="color: var(--primary-color);">Services</a></li>
                    <li><a href="dashboard.php#faq-contact-section">Contact Us</a></li>
                    <li><a href="profile.php">Account</a></li>
                </ul>
            </nav>
        </header>
    </div>

    <div class="main-container">
        
        <?php echo $booking_message; ?>

        <div class="choice-banner">
            <a href="dashboard.php" class="back-circle">
                <!-- Circular back button per mockup -->
            </a>
            <div class="choice-text">
                <h3>Great choice!</h3>
                <p>What kind of hair styling are you feeling today?</p>
            </div>
            <div class="search-container">
                <input type="text" placeholder="Type something to search...">
                <i class="fas fa-search"></i>
            </div>
        </div>

        <div class="sub-services-grid">
            <?php foreach ($sub_services as $sub): ?>
                <a href="javascript:void(0);" class="sub-card" onclick="toggleExpanded(<?php echo $sub['id']; ?>)">
                    <img src="<?php echo getServiceImage($sub['image_path'] ?? '', $sub['name']); ?>" alt="<?php echo htmlspecialchars($sub['name']); ?>">
                    <div class="sub-card-label"><?php echo htmlspecialchars($sub['name']); ?></div>
                </a>
            <?php endforeach; ?>
        </div>

        <?php foreach ($nested_items as $sub_id => $data): ?>
            <div id="expanded-<?php echo $sub_id; ?>" class="expanded-section">
                <div class="expanded-header">
                    <h2><?php echo htmlspecialchars($data['sub_service_name']); ?></h2>
                    <p>Pick what kind of hair cut you'd like.</p>
                    <p class="price-note"><i class="fa-solid fa-circle-info"></i> Prices may vary depending on hair length, thickness, and complexity of the service.</p>
                </div>
                <div class="item-grid">
                    <?php foreach ($data['items'] as $item): ?>
                        <div class="item-card" onclick="selectItem(<?php echo $item['item_id']; ?>)">
                            <img src="<?php echo getServiceImage($item['image_path'] ?? '', $item['name']); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>">
                            <div class="item-info">
                                <h4><?php echo htmlspecialchars($item['name']); ?></h4>
                                <div class="item-meta">
                                    <span class="item-badge price"><i class="fa-solid fa-tag"></i> <?php $pr=$item['price']??'0';$prP=substr($pr,-1)==='+';$prN=(float)($prP?substr($pr,0,-1):$pr);$pm=$item['price_max']??null;$pmP=substr($pm??'',-1)==='+';$pmN=$pmP?substr($pm,0,-1):$pm;$minS='&#8369;'.number_format($prN,0).($prP?'+':'');echo($pm&&is_numeric($pmN)&&(float)$pmN>0)?$minS.' &ndash; &#8369;'.number_format((float)$pmN,0).($pmP?'+':''):$minS; ?></span>
                                    <span class="item-badge duration"><i class="fa-regular fa-clock"></i> ~<?php echo $item['duration_minutes']; ?> min</span>
                                </div>
                                <p><?php echo htmlspecialchars($item['description']); ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- Shared Booking Section -->
        <div id="booking-section" class="booking-section">
            <form action="hair_styling.php" method="POST">
                <input type="hidden" name="service_item_id" id="selected_item_id" value="">
                <input type="hidden" name="appointment_date" id="appointment_date" value="" required>
                
                <div class="booking-header">
                    <h2>Select Date & Time</h2>
                    <p>When would you like to visit?</p>
                </div>
                
                <div class="booking-content">
                    <div class="calendar-card">
                        <div class="calendar-header">
                            <span id="cal-month-year"></span>
                            <div class="cal-nav">
                                <button type="button" onclick="changeMonth(-1)">&lt;</button>
                                <button type="button" onclick="changeMonth(1)">&gt;</button>
                            </div>
                        </div>
                        <div class="calendar-grid-header">
                            <div>S</div><div>M</div><div>T</div><div>W</div><div>T</div><div>F</div><div>S</div>
                        </div>
                        <div class="calendar-grid" id="calendar-days"></div>
                    </div>
                    
                    <div class="time-selection">
                        <div class="time-input-group">
                            <label>Select time:</label>
                            <input type="time" name="appointment_time" required class="time-pill">
                        </div>
                        <div class="time-input-group">
                            <label>Select time:</label>
                            <input type="time" name="appointment_time_end" class="time-pill">
                        </div>
                    </div>
                </div>
                
                <div class="booking-actions">
                    <button type="button" class="btn-cancel" onclick="closeBooking()">Cancel</button>
                    <button type="submit" class="btn-book">Book Appointment</button>
                </div>
            </form>
        </div>
    </div>

    <footer>
        <div class="footer-logo">
            <img src="assets/images/logo.png" alt="Lumière Studio">
        </div>
        <div class="footer-links">
            <div class="footer-column">
                <a href="#">Return Policy</a>
                <a href="#">Cookie Policy</a>
                <a href="#">Privacy Policy</a>
            </div>
            <div class="footer-column">
                <a href="#">Return Policy</a>
                <a href="#">Cookie Policy</a>
                <a href="#">Privacy Policy</a>
            </div>
            <div class="footer-column">
                <a href="#">Return Policy</a>
                <a href="#">Cookie Policy</a>
                <a href="#">Privacy Policy</a>
            </div>
        </div>
        <div class="footer-social">
            <a href="#"><i class="fab fa-facebook-f"></i></a>
            <a href="#"><i class="fab fa-instagram"></i></a>
            <a href="#"><i class="fab fa-youtube"></i></a>
        </div>
    </footer>

    <script>
        function toggleExpanded(id) {
            var target = document.getElementById('expanded-' + id);
            var isCurrentlyActive = target && target.classList.contains('active');

            // Close all expanded blocks
            var sections = document.querySelectorAll('.expanded-section');
            sections.forEach(function(sec) {
                sec.classList.remove('active');
            });
            
            // Also close booking section if open
            closeBooking();

            // Toggling open
            if (target && !isCurrentlyActive) {
                target.classList.add('active');
                
                setTimeout(function() {
                    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 150);
            }
        }

        let currentDate = new Date();
        
        function renderCalendar() {
            const daysGrid = document.getElementById('calendar-days');
            if(!daysGrid) return;
            daysGrid.innerHTML = '';
            
            const monthYear = document.getElementById('cal-month-year');
            const year = currentDate.getFullYear();
            const month = currentDate.getMonth();
            const monthNames = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
            
            monthYear.textContent = monthNames[month] + " " + year;
            
            const firstDay = new Date(year, month, 1).getDay();
            const daysInMonth = new Date(year, month + 1, 0).getDate();
            
            for (let i = 0; i < firstDay; i++) {
                daysGrid.innerHTML += '<div></div>';
            }
            
            for (let i = 1; i <= daysInMonth; i++) {
                const dateStr = year + '-' + String(month+1).padStart(2, '0') + '-' + String(i).padStart(2, '0');
                const div = document.createElement('div');
                div.className = 'cal-day';
                div.textContent = i;
                div.onclick = function() {
                    document.querySelectorAll('.cal-day').forEach(el => el.classList.remove('selected'));
                    div.classList.add('selected');
                    document.getElementById('appointment_date').value = dateStr;
                };
                daysGrid.appendChild(div);
            }
        }

        function changeMonth(dir) {
            currentDate.setMonth(currentDate.getMonth() + dir);
            renderCalendar();
        }

        function selectItem(itemId) {
            document.getElementById('selected_item_id').value = itemId;
            document.getElementById('appointment_date').value = ""; // Reset date
            renderCalendar(); // Re-render calendar to clear selections
            
            var bookingSec = document.getElementById('booking-section');
            if (!bookingSec.classList.contains('active')) {
                bookingSec.classList.add('active');
            }
            
            setTimeout(function() {
                bookingSec.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }, 150);
        }

        function closeBooking() {
            var bookingSec = document.getElementById('booking-section');
            if (bookingSec) {
                bookingSec.classList.remove('active');
            }
        }

        document.addEventListener("DOMContentLoaded", function() {
            renderCalendar();
        });
    </script>
    <script src="assets/js/toast.js"></script>
    <script src="assets/js/script.js"></script>
</body>
</html>
