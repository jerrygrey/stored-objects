<?php

class database_connection extends mysqli {
	
	public function __construct (  ) {
		
		$driver = new mysqli_driver;
		
		$driver->report_mode = MYSQLI_REPORT_ALL & ~MYSQLI_REPORT_INDEX;
		
		parent::__construct();
		
		parent::real_connect();
		
		parent::select_db('db');
		
	}
	
	public function __destruct () {
		
		$this->close();
		
	}
	
}
