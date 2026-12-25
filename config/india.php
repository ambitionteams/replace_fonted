<?php

/*
| Indian addresses (owner 2026-12-25): the state is chosen first, then a city from that state's list (or typed), and the
| PIN code must belong to the state. Keys are the GST state codes of billing.states. Kept here so the address form never
| calls an outside service. Read through App\Support\IndianAddress.
*/

return [
    // First two digits of a PIN code => the states that use them. 90 to 99 is the army post (any state).
    'pin_states' => [
        '11' => ['07'], '12' => ['06'], '13' => ['06'], '14' => ['03', '04'], '15' => ['03'], '16' => ['04', '03'], '17' => ['02'],
        '18' => ['01'], '19' => ['01', '38'],
        '20' => ['09'], '21' => ['09'], '22' => ['09'], '23' => ['09'], '24' => ['09', '05'], '25' => ['09'], '26' => ['09', '05'],
        '27' => ['09'], '28' => ['09'],
        '30' => ['08'], '31' => ['08'], '32' => ['08'], '33' => ['08'], '34' => ['08'],
        '36' => ['24', '26'], '37' => ['24'], '38' => ['24'], '39' => ['24', '26'],
        '40' => ['27', '30'], '41' => ['27'], '42' => ['27'], '43' => ['27'], '44' => ['27'],
        '45' => ['23'], '46' => ['23'], '47' => ['23'], '48' => ['23'], '49' => ['22'],
        '50' => ['36', '37'], '51' => ['37'], '52' => ['37'], '53' => ['37', '34'],
        '56' => ['29'], '57' => ['29'], '58' => ['29'], '59' => ['29'],
        '60' => ['33', '34'], '61' => ['33'], '62' => ['33'], '63' => ['33'], '64' => ['33'],
        '67' => ['32', '34'], '68' => ['32', '31'], '69' => ['32'],
        '70' => ['19'], '71' => ['19'], '72' => ['19'], '73' => ['19', '11'], '74' => ['19', '35'],
        '75' => ['21'], '76' => ['21'], '77' => ['21'],
        '78' => ['18', '12', '17'], '79' => ['12', '13', '14', '15', '16', '17', '18'],
        '80' => ['10'], '81' => ['10', '20'], '82' => ['10', '20'], '83' => ['20'], '84' => ['10'], '85' => ['10'],
    ],

    'cities' => [
        '01' => ['Anantnag', 'Awantipora', 'Bandipora', 'Baramulla', 'Budgam', 'Doda', 'Ganderbal', 'Jammu', 'Kathua', 'Katra', 'Kishtwar', 'Kulgam', 'Kupwara', 'Poonch', 'Pulwama', 'Rajouri', 'Ramban', 'Reasi', 'Samba', 'Shopian', 'Sopore', 'Srinagar', 'Udhampur'],
        '02' => ['Baddi', 'Bilaspur', 'Chamba', 'Dalhousie', 'Dharamshala', 'Hamirpur', 'Kangra', 'Keylong', 'Kullu', 'Manali', 'Mandi', 'Nahan', 'Nalagarh', 'Palampur', 'Paonta Sahib', 'Parwanoo', 'Reckong Peo', 'Shimla', 'Solan', 'Sundernagar', 'Una'],
        '03' => ['Abohar', 'Amritsar', 'Barnala', 'Batala', 'Bathinda', 'Dera Bassi', 'Faridkot', 'Fatehgarh Sahib', 'Fazilka', 'Ferozepur', 'Gurdaspur', 'Hoshiarpur', 'Jagraon', 'Jalandhar', 'Kapurthala', 'Khanna', 'Kharar', 'Ludhiana', 'Malerkotla', 'Mansa', 'Moga', 'Mohali', 'Muktsar', 'Nawanshahr', 'Pathankot', 'Patiala', 'Phagwara', 'Rajpura', 'Rupnagar', 'Sangrur', 'Tarn Taran', 'Zirakpur'],
        '04' => ['Chandigarh', 'Manimajra'],
        '05' => ['Almora', 'Bageshwar', 'Chamoli', 'Champawat', 'Dehradun', 'Haldwani', 'Haridwar', 'Kashipur', 'Kotdwar', 'Mussoorie', 'Nainital', 'Pauri', 'Pithoragarh', 'Ramnagar', 'Rishikesh', 'Roorkee', 'Rudraprayag', 'Rudrapur', 'Tehri', 'Uttarkashi'],
        '06' => ['Ambala', 'Bahadurgarh', 'Bhiwani', 'Charkhi Dadri', 'Faridabad', 'Fatehabad', 'Gurugram', 'Hansi', 'Hisar', 'Jhajjar', 'Jind', 'Kaithal', 'Karnal', 'Kurukshetra', 'Mahendragarh', 'Narnaul', 'Nuh', 'Palwal', 'Panchkula', 'Panipat', 'Rewari', 'Rohtak', 'Sirsa', 'Sonipat', 'Yamunanagar'],
        '07' => ['Delhi', 'Central Delhi', 'Dwarka', 'East Delhi', 'Narela', 'New Delhi', 'North Delhi', 'North East Delhi', 'North West Delhi', 'Rohini', 'Shahdara', 'South Delhi', 'South East Delhi', 'South West Delhi', 'West Delhi'],
        '08' => ['Ajmer', 'Alwar', 'Balotra', 'Banswara', 'Baran', 'Barmer', 'Beawar', 'Bharatpur', 'Bhilwara', 'Bhiwadi', 'Bikaner', 'Bundi', 'Chittorgarh', 'Churu', 'Dausa', 'Dholpur', 'Dungarpur', 'Hanumangarh', 'Jaipur', 'Jaisalmer', 'Jalore', 'Jhalawar', 'Jhunjhunu', 'Jodhpur', 'Karauli', 'Kishangarh', 'Kota', 'Mount Abu', 'Nagaur', 'Pali', 'Pratapgarh', 'Rajsamand', 'Sawai Madhopur', 'Sikar', 'Sirohi', 'Sri Ganganagar', 'Tonk', 'Udaipur'],
        '09' => ['Agra', 'Akbarpur', 'Aligarh', 'Amethi', 'Amroha', 'Auraiya', 'Ayodhya', 'Azamgarh', 'Baghpat', 'Bahraich', 'Ballia', 'Balrampur', 'Banda', 'Barabanki', 'Bareilly', 'Basti', 'Bhadohi', 'Bijnor', 'Budaun', 'Bulandshahr', 'Chandauli', 'Chitrakoot', 'Deoria', 'Etah', 'Etawah', 'Farrukhabad', 'Fatehpur', 'Firozabad', 'Ghaziabad', 'Ghazipur', 'Gonda', 'Gorakhpur', 'Greater Noida', 'Hamirpur', 'Hapur', 'Hardoi', 'Hathras', 'Jaunpur', 'Jhansi', 'Kannauj', 'Kanpur', 'Kasganj', 'Kaushambi', 'Kushinagar', 'Lakhimpur Kheri', 'Lalitpur', 'Loni', 'Lucknow', 'Maharajganj', 'Mahoba', 'Mainpuri', 'Mathura', 'Mau', 'Meerut', 'Mirzapur', 'Modinagar', 'Moradabad', 'Muzaffarnagar', 'Noida', 'Orai', 'Pilibhit', 'Pratapgarh', 'Prayagraj', 'Raebareli', 'Rampur', 'Saharanpur', 'Sambhal', 'Sant Kabir Nagar', 'Shahjahanpur', 'Shamli', 'Shravasti', 'Siddharthnagar', 'Sitapur', 'Sonbhadra', 'Sultanpur', 'Unnao', 'Varanasi', 'Vrindavan'],
        '10' => ['Araria', 'Arrah', 'Arwal', 'Aurangabad', 'Banka', 'Begusarai', 'Bettiah', 'Bhabua', 'Bhagalpur', 'Bihar Sharif', 'Buxar', 'Chhapra', 'Danapur', 'Darbhanga', 'Dehri', 'Gaya', 'Gopalganj', 'Hajipur', 'Jamui', 'Jehanabad', 'Katihar', 'Khagaria', 'Kishanganj', 'Lakhisarai', 'Madhepura', 'Madhubani', 'Motihari', 'Munger', 'Muzaffarpur', 'Nawada', 'Patna', 'Purnia', 'Rajgir', 'Rohtas', 'Saharsa', 'Samastipur', 'Sasaram', 'Sheikhpura', 'Sheohar', 'Sitamarhi', 'Siwan', 'Supaul', 'Vaishali'],
        '11' => ['Gangtok', 'Geyzing', 'Jorethang', 'Mangan', 'Namchi', 'Pakyong', 'Rangpo', 'Singtam', 'Soreng'],
        '12' => ['Along', 'Bomdila', 'Changlang', 'Itanagar', 'Khonsa', 'Naharlagun', 'Namsai', 'Pasighat', 'Roing', 'Seppa', 'Tawang', 'Tezu', 'Ziro'],
        '13' => ['Chumoukedima', 'Dimapur', 'Kiphire', 'Kohima', 'Longleng', 'Mokokchung', 'Mon', 'Peren', 'Phek', 'Tuensang', 'Wokha', 'Zunheboto'],
        '14' => ['Bishnupur', 'Chandel', 'Churachandpur', 'Imphal', 'Jiribam', 'Kakching', 'Kangpokpi', 'Moreh', 'Senapati', 'Tamenglong', 'Thoubal', 'Ukhrul'],
        '15' => ['Aizawl', 'Champhai', 'Hnahthial', 'Khawzawl', 'Kolasib', 'Lawngtlai', 'Lunglei', 'Mamit', 'Saiha', 'Saitual', 'Serchhip'],
        '16' => ['Agartala', 'Ambassa', 'Belonia', 'Bishalgarh', 'Dharmanagar', 'Kailashahar', 'Khowai', 'Sabroom', 'Sonamura', 'Teliamura', 'Udaipur'],
        '17' => ['Baghmara', 'Jowai', 'Khliehriat', 'Mawkyrwat', 'Nongpoh', 'Nongstoin', 'Resubelpara', 'Shillong', 'Tura', 'Williamnagar'],
        '18' => ['Barpeta', 'Biswanath Chariali', 'Bongaigaon', 'Dhemaji', 'Dhubri', 'Dibrugarh', 'Diphu', 'Goalpara', 'Golaghat', 'Guwahati', 'Haflong', 'Hailakandi', 'Hojai', 'Jorhat', 'Karimganj', 'Kokrajhar', 'Lakhimpur', 'Mangaldoi', 'Morigaon', 'Nagaon', 'Nalbari', 'Sibsagar', 'Silchar', 'Tezpur', 'Tinsukia', 'Udalguri'],
        '19' => ['Alipurduar', 'Asansol', 'Bally', 'Balurghat', 'Bankura', 'Barasat', 'Barrackpore', 'Baruipur', 'Berhampore', 'Bidhannagar', 'Bolpur', 'Burdwan', 'Chandannagar', 'Cooch Behar', 'Darjeeling', 'Diamond Harbour', 'Durgapur', 'Haldia', 'Howrah', 'Hooghly', 'Jalpaiguri', 'Jhargram', 'Kalimpong', 'Kalyani', 'Kharagpur', 'Kolkata', 'Krishnanagar', 'Malda', 'Medinipur', 'Purulia', 'Raiganj', 'Serampore', 'Siliguri', 'Suri', 'Tamluk'],
        '20' => ['Bokaro', 'Chaibasa', 'Chatra', 'Daltonganj', 'Deoghar', 'Dhanbad', 'Dumka', 'Garhwa', 'Ghatshila', 'Giridih', 'Godda', 'Gumla', 'Hazaribagh', 'Jamshedpur', 'Jamtara', 'Khunti', 'Koderma', 'Latehar', 'Lohardaga', 'Pakur', 'Phusro', 'Ramgarh', 'Ranchi', 'Sahibganj', 'Seraikela', 'Simdega'],
        '21' => ['Angul', 'Balangir', 'Balasore', 'Bargarh', 'Baripada', 'Berhampur', 'Bhadrak', 'Bhawanipatna', 'Bhubaneswar', 'Boudh', 'Cuttack', 'Deogarh', 'Dhenkanal', 'Jagatsinghpur', 'Jajpur', 'Jeypore', 'Jharsuguda', 'Kendrapara', 'Keonjhar', 'Koraput', 'Malkangiri', 'Nabarangpur', 'Nayagarh', 'Nuapada', 'Paradip', 'Paralakhemundi', 'Phulbani', 'Puri', 'Rayagada', 'Rourkela', 'Sambalpur', 'Sonepur', 'Sundargarh'],
        '22' => ['Ambikapur', 'Baikunthpur', 'Balod', 'Baloda Bazar', 'Bemetara', 'Bhilai', 'Bijapur', 'Bilaspur', 'Dantewada', 'Dhamtari', 'Durg', 'Gariaband', 'Jagdalpur', 'Janjgir', 'Jashpur', 'Kanker', 'Kawardha', 'Kondagaon', 'Korba', 'Mahasamund', 'Mungeli', 'Narayanpur', 'Raigarh', 'Raipur', 'Rajnandgaon', 'Sukma', 'Surajpur'],
        '23' => ['Agar Malwa', 'Alirajpur', 'Anuppur', 'Ashoknagar', 'Balaghat', 'Barwani', 'Betul', 'Bhind', 'Bhopal', 'Burhanpur', 'Chhatarpur', 'Chhindwara', 'Damoh', 'Datia', 'Dewas', 'Dhar', 'Dindori', 'Guna', 'Gwalior', 'Harda', 'Indore', 'Itarsi', 'Jabalpur', 'Jhabua', 'Katni', 'Khandwa', 'Khargone', 'Mandla', 'Mandsaur', 'Morena', 'Nagda', 'Narmadapuram', 'Narsinghpur', 'Neemuch', 'Panna', 'Pithampur', 'Raisen', 'Rajgarh', 'Ratlam', 'Rewa', 'Sagar', 'Satna', 'Sehore', 'Seoni', 'Shahdol', 'Shajapur', 'Sheopur', 'Shivpuri', 'Sidhi', 'Singrauli', 'Tikamgarh', 'Ujjain', 'Umaria', 'Vidisha'],
        '24' => ['Ahmedabad', 'Amreli', 'Anand', 'Ankleshwar', 'Bharuch', 'Bhavnagar', 'Bhuj', 'Botad', 'Chhota Udaipur', 'Dahod', 'Deesa', 'Dwarka', 'Gandhidham', 'Gandhinagar', 'Godhra', 'Gondal', 'Himatnagar', 'Jamnagar', 'Junagadh', 'Kalol', 'Kheda', 'Mehsana', 'Modasa', 'Morbi', 'Mundra', 'Nadiad', 'Navsari', 'Palanpur', 'Patan', 'Porbandar', 'Rajkot', 'Rajpipla', 'Surat', 'Surendranagar', 'Vadodara', 'Valsad', 'Vapi', 'Veraval', 'Vyara'],
        '26' => ['Daman', 'Diu', 'Silvassa'],
        '27' => ['Ahilyanagar', 'Akola', 'Ambernath', 'Amravati', 'Badlapur', 'Baramati', 'Beed', 'Bhandara', 'Bhiwandi', 'Buldhana', 'Chandrapur', 'Chhatrapati Sambhajinagar', 'Dharashiv', 'Dhule', 'Dombivli', 'Gadchiroli', 'Gondia', 'Hingoli', 'Ichalkaranji', 'Jalgaon', 'Jalna', 'Kalyan', 'Karad', 'Kolhapur', 'Latur', 'Lonavala', 'Malegaon', 'Mira Bhayandar', 'Mumbai', 'Nagpur', 'Nanded', 'Nandurbar', 'Nashik', 'Navi Mumbai', 'Palghar', 'Panvel', 'Parbhani', 'Pimpri Chinchwad', 'Pune', 'Raigad', 'Ratnagiri', 'Sangli', 'Satara', 'Shirdi', 'Sindhudurg', 'Solapur', 'Thane', 'Ulhasnagar', 'Vasai Virar', 'Wardha', 'Washim', 'Yavatmal'],
        '29' => ['Bagalkot', 'Ballari', 'Belagavi', 'Bengaluru', 'Bidar', 'Chamarajanagar', 'Chikkaballapur', 'Chikkamagaluru', 'Chitradurga', 'Davanagere', 'Dharwad', 'Gadag', 'Hassan', 'Haveri', 'Hosapete', 'Hubballi', 'Kalaburagi', 'Karwar', 'Kolar', 'Koppal', 'Madikeri', 'Mandya', 'Mangaluru', 'Mysuru', 'Raichur', 'Ramanagara', 'Shivamogga', 'Tumakuru', 'Udupi', 'Vijayapura', 'Yadgir'],
        '30' => ['Bicholim', 'Canacona', 'Curchorem', 'Mapusa', 'Margao', 'Mormugao', 'Panaji', 'Pernem', 'Ponda', 'Quepem', 'Sanquelim', 'Vasco da Gama'],
        '31' => ['Agatti', 'Amini', 'Andrott', 'Kavaratti', 'Minicoy'],
        '32' => ['Adoor', 'Alappuzha', 'Aluva', 'Attingal', 'Chalakudy', 'Changanassery', 'Ernakulam', 'Guruvayur', 'Idukki', 'Kalpetta', 'Kannur', 'Kasaragod', 'Kayamkulam', 'Kochi', 'Kollam', 'Kottayam', 'Kozhikode', 'Malappuram', 'Manjeri', 'Ottapalam', 'Palakkad', 'Pathanamthitta', 'Perinthalmanna', 'Thalassery', 'Thiruvalla', 'Thiruvananthapuram', 'Thodupuzha', 'Thrissur', 'Tirur', 'Vadakara'],
        '33' => ['Ariyalur', 'Avadi', 'Chengalpattu', 'Chennai', 'Coimbatore', 'Cuddalore', 'Dharmapuri', 'Dindigul', 'Erode', 'Hosur', 'Kallakurichi', 'Kanchipuram', 'Karaikudi', 'Karur', 'Krishnagiri', 'Kumbakonam', 'Madurai', 'Mayiladuthurai', 'Nagapattinam', 'Nagercoil', 'Namakkal', 'Neyveli', 'Ooty', 'Perambalur', 'Pollachi', 'Pudukkottai', 'Rajapalayam', 'Ramanathapuram', 'Ranipet', 'Salem', 'Sivaganga', 'Sivakasi', 'Tambaram', 'Tenkasi', 'Thanjavur', 'Theni', 'Thoothukudi', 'Tiruchirappalli', 'Tirunelveli', 'Tirupathur', 'Tiruppur', 'Tiruvallur', 'Tiruvannamalai', 'Tiruvarur', 'Vellore', 'Viluppuram', 'Virudhunagar'],
        '34' => ['Karaikal', 'Mahe', 'Puducherry', 'Yanam'],
        '35' => ['Car Nicobar', 'Diglipur', 'Mayabunder', 'Port Blair', 'Rangat'],
        '36' => ['Adilabad', 'Bhongir', 'Gadwal', 'Hanamkonda', 'Hyderabad', 'Jagtial', 'Jangaon', 'Kamareddy', 'Karimnagar', 'Khammam', 'Kothagudem', 'Mahabubabad', 'Mahabubnagar', 'Mancherial', 'Medak', 'Medchal', 'Mulugu', 'Nagarkurnool', 'Nalgonda', 'Narayanpet', 'Nirmal', 'Nizamabad', 'Peddapalli', 'Ramagundam', 'Sangareddy', 'Secunderabad', 'Siddipet', 'Sircilla', 'Suryapet', 'Vikarabad', 'Wanaparthy', 'Warangal'],
        '37' => ['Adoni', 'Amalapuram', 'Amaravati', 'Anakapalli', 'Anantapur', 'Bapatla', 'Bhimavaram', 'Chirala', 'Chittoor', 'Eluru', 'Gudivada', 'Guntakal', 'Guntur', 'Hindupur', 'Kadapa', 'Kakinada', 'Kurnool', 'Machilipatnam', 'Madanapalle', 'Mangalagiri', 'Nandyal', 'Narasaraopet', 'Nellore', 'Ongole', 'Parvathipuram', 'Proddatur', 'Puttaparthi', 'Rajahmundry', 'Rayachoti', 'Srikakulam', 'Tadepalligudem', 'Tenali', 'Tirupati', 'Vijayawada', 'Visakhapatnam', 'Vizianagaram'],
        '38' => ['Drass', 'Kargil', 'Leh', 'Nubra', 'Zanskar'],
        '97' => [],
    ],
];
