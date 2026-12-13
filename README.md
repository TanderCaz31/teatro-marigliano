# Teatro Marigliano
A university project turned learning project, this Laravel app started as my final university project submission and I've kept building onto it to develop my skills.

The app is designed as a solution for a fictional theater company, a website in which users can view upcoming performances and book tickets for them. Besides basic user features like filters or account creation, the app features admin role users and maintenance operations. This includes editing an existing show or performance information, adding new shows, viewing all user bookings and canceling upcoming tickets.

### How AI was used in this project
My approach was simple, AI (Claude in my case) wrote the frontend while I wrote every line of code in the backend. While these days AI models are great and could do both, I strongly believe that by typing and thinking about the backend code myself I'll learn a lot more than otherwise. That said, I read through all the frontend code that was written to learn how things were achieved by the AI.


## Tech stack

- **Backend:** Laravel 12 (PHP 8.5), PHPUnit
- **Frontend:** Vue 3 + Inertia.js 2, Tailwind CSS, Vite (scaffolded with Laravel Breeze)
- **Database:** MySQL 8.4
- **Dev environment:** Docker via Laravel Sail, Makefile
- **Mail:** Mailpit

## Getting started

### Prerequisites
- Git
- Docker Desktop

  No PHP, Composer or Node needed on your machine thanks to Docker.

### Installation
Please note that for Windows machines the installation should happen inside a WSL2 terminal (Ubuntu). The terminal should have make installed and Docker Desktop needs WSL integration active.
1. Clone the repo, if cloned in WSL you will experience much faster load times
2. Start Docker Desktop and ensure "Docker Engine" is running
3. Run 'make install' while port 80 is not used up, with the terminal open on the project folder

Then open http://localhost once the installation process is complete.

If make commands cannot be used successfully, please view the Makefile on the repo to see the full commands behind the "make" shortcut.

### Using the app
These two users can be used while the app is running:\
ADMIN User\
email: admin@gmail.com\
password: password

MEMBER User\
email: member@gmail.com\
password: password

Makefile is full of useful commands to use while testing out the app. "make test" can be used to run the test suite, "make down" can be used to shut down the Docker container while "make up" can turn it on, if necessary.\
The command "make freshseed" is also present to empty out and repopulate the database with new data.


### Notifications

To view the notifications fired within the app, you can navigate to http://localhost:8025
