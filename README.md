# QUICKBITE
### Campus Food Delivery, Made Simple.

QuickBite is a web-based campus food delivery system developed as part of a Web Design Final Project at the T.A. Marryshow Community College (TAMCC).

The system was created to make food delivery within the campus community easier by allowing students to request food, select available delivery workers and track their orders.

---

## 1. Project Overview

Students are sometimes busy attending classes, studying or completing assignments and may not have enough time to leave their location to get food.

QuickBite provides a simple solution by connecting students with approved campus delivery workers through an online platform.

Instead of using an online restaurant menu, students can describe the food they want and provide the pickup and delivery locations.

**Project Name:** QuickBite  
**Project Type:** Web-Based Campus Food Delivery System  
**Institution:** T.A. Marryshow Community College (TAMCC)  
**Developer:** Trendie Dowden

---

## 2. Purpose and Objectives

The main purpose of QuickBite is to provide a convenient online platform where students can request food delivery on campus and follow the progress of their requests.

The objectives are to:

- Make food requests easier to submit.
- Connect students with available delivery workers.
- Allow workers to manage assigned requests.
- Allow administrators to approve and manage workers.
- Improve communication between students and workers.
- Provide order tracking and status updates.

---

## 3. User Roles

QuickBite has three main user roles.

### Student
Students can:
- Create an account and log in.
- Submit food requests.
- Choose an available delivery worker.
- Enter pickup and delivery locations.
- Track their orders.
- Communicate through order chat.
- Delete their own pending orders.

### Worker
Workers can:
- Apply for an account.
- Wait for administrator approval.
- Set their availability.
- View assigned requests.
- Accept delivery requests.
- Update order statuses.
- Communicate with students through tracking chat.

### Administrator
Administrators can:
- Review worker applications.
- Approve or reject applicants.
- Manage worker availability.
- Edit worker details.
- Suspend or restore workers.
- Monitor orders and system activity.

---

## 4. Main Features

QuickBite includes several features designed to make campus food delivery easier.

**Account Registration and Login**

Users can register and log in to access their accounts. Different roles have access to their own sections of the system.

**Worker Approval**

New worker accounts must be reviewed and approved by an administrator before they can provide delivery services.

**Availability Controls**

Approved workers can mark themselves as available or unavailable.

**Food Request Form**

Students can enter food descriptions, pickup locations and delivery locations when submitting requests.

**Order Tracking**

Students can follow the progress of their requests through order status updates.

**Order Chat**

Students and their assigned workers can communicate through messages connected to their orders.

**Order Management**

Workers can accept and update assigned requests, while students can remove their own pending orders.

---

## 5. How QuickBite Works

The system follows a simple request process:

1. The student logs in and creates a food request.
2. The student selects an available worker.
3. The worker receives the assigned request.
4. The worker accepts the request.
5. The worker updates the order status as delivery progresses.
6. The food is delivered to the student.
7. The worker marks the request as delivered.

**Payment Method:** Payments are handled directly between the student and worker using cash. QuickBite does not process online payments.

---

## 6. Technologies Used

The following technologies and tools were used to develop QuickBite.

| Technology | Purpose |
|---|---|
| HTML | Website structure and forms |
| CSS | Styling, layout and responsive design |
| JavaScript | Browser interactions and confirmations |
| PHP | Server-side processing and access control |
| PostgreSQL | Database management and storage |
| PDO | PHP database connection |
| XAMPP | Local development environment |
| pgAdmin 4 | PostgreSQL database management |
| GitHub | Project repository and version control |
| GitHub Desktop | Managing commits and pushing changes |
| Render | Hosting the live PHP application |
| Aiven | Hosting the PostgreSQL database |

---

## 7. Database Design

QuickBite uses PostgreSQL to store and manage its information.

The system includes three main database tables.

### Users
Stores user account information, including:
- Name
- Email
- Password hash
- User role
- Approval status
- Availability status
- Suspension status

### Delivery Requests
Stores information about food requests, including:
- Student who submitted the request
- Selected worker
- Food description
- Pickup location
- Delivery location
- Order status
- Payment status

### Messages
Stores chat messages, including:
- Related order
- User who sent the message
- Message content

The database relationships connect delivery requests to students and workers, while messages are linked to their related orders and senders.

---

## 8. Hosting and Deployment

QuickBite is hosted online using Render and Aiven.

- **Render:** Hosts the live PHP application.
- **Aiven:** Provides the hosted PostgreSQL database.

GitHub and GitHub Desktop are used to manage project files and updates.

When changes are made to the website, they are committed and pushed to GitHub. Render then redeploys the application so the updated version can be accessed online.

---

## 9. Challenges Encountered

Several challenges were experienced during the development of QuickBite.

### Database Connection
Configuring the application to connect to the hosted database required environment variables and SSL connection settings.

### PHP Session and Header Warnings
Some PHP warnings occurred because output was being sent before session and header operations. These issues were corrected by preventing early output and saving PHP files using UTF-8 without BOM.

### Missing Database Connection
A dashboard error occurred because the database connection file was not included. Adding the required include statement corrected the issue.

### Database Migration
The application was updated from MySQL to PostgreSQL. This required changes to the PHP connection and SQL statements.

### PostgreSQL Driver and Connection
The correct PostgreSQL PDO driver and Aiven connection settings had to be configured.

### Worker Registration Boolean Error
An error occurred because worker registration initially sent an invalid Boolean value. Explicitly converting the approval value to BOOLEAN fixed the issue.

### Deployment Workflow
Learning how to commit and push changes through GitHub Desktop and wait for Render to redeploy was another part of the development process.

Working through these challenges helped improve my understanding of debugging, database connections and website deployment.

---

## 10. Use of Artificial Intelligence

Artificial Intelligence (AI) was used as a support tool during development.

It assisted with:
- Explaining PHP and database code.
- Identifying errors and suggesting possible solutions.
- Understanding database connections.
- Brainstorming website layouts and design ideas.
- Improving CSS styling.
- Supporting the development of features such as role permissions, order handling and chat.

AI did not replace testing or decision-making. Suggested code was reviewed, adapted and tested throughout the development process.

---

## 11. Limitations

Although QuickBite provides several useful features, there are some limitations.

- Payments are handled directly between students and workers.
- The system does not currently include GPS or live map tracking.
- Students enter food requests manually instead of selecting from a restaurant menu.
- Worker availability depends on workers updating their status.

---

## 12. Future Improvements

Possible improvements that could be added to QuickBite include:

- Email verification for new accounts.
- Email or in-app notifications.
- A clearer price quotation and confirmation process.
- Optional map-based pickup and delivery locations.
- Improved order history and reporting.
- Additional testing with real users.
- More improvements to the overall user experience.

---

## 13. Project Reflection

Developing QuickBite provided an opportunity to apply web design and programming skills to a practical problem within the TAMCC community.

Throughout the project, I learned how to connect a PHP application to a PostgreSQL database using PDO, manage user sessions and permissions, create related database tables and troubleshoot errors.

I also gained experience using GitHub for version control and Render for deploying a live website.

The project showed me that creating a working web application requires planning, problem-solving, patience and continuous testing.

---

## 14. Live Website

QuickBite is available online.

**Website:** https://quickbite-hht3.onrender.com

**Direct Homepage:** https://quickbite-hht3.onrender.com/index.php

---

## 15. Conclusion

QuickBite was developed to provide a simple and convenient food delivery solution for the TAMCC community.

By connecting students, delivery workers and administrators, the system helps organise food requests, manage deliveries and improve communication.

Although there are still improvements that could be made, QuickBite demonstrates how web technologies can be used to create a practical solution to an everyday campus problem.

---

**QUICKBITE – Campus Food Delivery, Made Simple.**
