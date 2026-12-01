INSERT IGNORE INTO categories (name, sort_order) VALUES
('Unlimited',1),('Ramen',2),('Korean',3),('Maki',4),('Sushi',5),('Platters',6),
('Meals',7),('Starters',8),('Sides',9),('Bento',10),('Filipino',11);

INSERT IGNORE INTO dining_tables (id,seats) VALUES
(1,2),(2,4),(3,4),(4,2),(5,4),(6,6),(7,4),(8,2),(9,6),(10,4);

INSERT IGNORE INTO menu_items (category_id,name,description,price,icon,is_featured)
SELECT c.id, seed.name, seed.description, seed.price, seed.icon, seed.featured
FROM (
  SELECT 'Unlimited' category,'Unlimited Maki, Ramen & Tempura' name,'1 hr 30 mins, ₱300 charge for leftovers.' description,599.00 price,'sparkles' icon,1 featured
  UNION ALL SELECT 'Ramen','Tantanmen','',199,'soup',1
  UNION ALL SELECT 'Ramen','Shoyu Ramen','',199,'soup',0
  UNION ALL SELECT 'Ramen','Chicken Ramen','',199,'soup',0
  UNION ALL SELECT 'Ramen','Miso Ramen','',199,'soup',0
  UNION ALL SELECT 'Ramen','Beef Ramen','',215,'soup',0
  UNION ALL SELECT 'Ramen','Seafood Ramen','',215,'soup',0
  UNION ALL SELECT 'Korean','Samyang','',210,'cooking-pot',0
  UNION ALL SELECT 'Korean','Ramyun','',210,'cooking-pot',0
  UNION ALL SELECT 'Korean','Black Noodles','',210,'cooking-pot',0
  UNION ALL SELECT 'Korean','Chapsae','',220,'cooking-pot',0
  UNION ALL SELECT 'Korean','Ttoekbokki','',200,'cooking-pot',0
  UNION ALL SELECT 'Korean','Cheesy Ttoekbokki','',220,'cooking-pot',0
  UNION ALL SELECT 'Maki','California Maki','8pcs. Crabstick, Mango, Cucumber, Tempura, Ebiko',145,'sushi',0
  UNION ALL SELECT 'Maki','Crazy Maki','8pcs. Crabstick, Mango, Cucumber, Tempura, Tempura Flakes',145,'sushi',0
  UNION ALL SELECT 'Maki','Crazy Tamago','8pcs. Tempura Flakes, Tamago',145,'sushi',0
  UNION ALL SELECT 'Maki','Kani Maki','8pcs. Crabstick',145,'sushi',0
  UNION ALL SELECT 'Maki','Salmon Kawa','8pcs. Salmon Skin',145,'sushi',0
  UNION ALL SELECT 'Maki','Tamago Maki','8pcs. Tamago',145,'sushi',0
  UNION ALL SELECT 'Maki','Futo Maki','6pcs. Tamago, Takwan, Kampyo, Crabstick, Cucumber, Mango',210,'sushi',0
  UNION ALL SELECT 'Maki','Spicy Salmon Lava Maki','8pcs. Salmon, Tempura Flakes',205,'sushi',0
  UNION ALL SELECT 'Maki','Cordon Blue Maki','8pcs. Ham, Cheese, Chicken',205,'sushi',0
  UNION ALL SELECT 'Maki','Cheesy Tempura Roll','8pcs. Ebi Tempura, Cheese',205,'sushi',0
  UNION ALL SELECT 'Maki','Crunchy Crab Roll','8pcs. Tempura, Salmon, Crabstick',255,'sushi',0
  UNION ALL SELECT 'Maki','Cheesy California Maki','8pcs. Crabstick, Mango, Cucumber, Cheese',205,'sushi',0
  UNION ALL SELECT 'Maki','Rainbow Maki','8pcs. Crabstick, Mango, Cucumber, Salmon, Tamago',205,'sushi',0
  UNION ALL SELECT 'Maki','Torch Salmon Roll','Salmon & Mango topped with Torch Salmon',265,'sushi',1
  UNION ALL SELECT 'Sushi','Baked Sushi Regular','',385,'sushi',1
  UNION ALL SELECT 'Sushi','Cheesy Baked Sushi','',435,'sushi',1
  UNION ALL SELECT 'Sushi','Salmon Sashimi','8 slices',345,'sushi',0
  UNION ALL SELECT 'Sushi','Mixed Sashimi','10 slices',395,'sushi',0
  UNION ALL SELECT 'Sushi','Cheesy Ebi Sushi','5pcs',225,'sushi',0
  UNION ALL SELECT 'Sushi','Salmon Sushi','5pcs',335,'sushi',0
  UNION ALL SELECT 'Sushi','Tamago Sushi','5pcs',130,'sushi',0
  UNION ALL SELECT 'Sushi','Kani Sushi','5pcs',145,'sushi',0
  UNION ALL SELECT 'Platters','Sampler','Cheesy Ebi Roll, California Maki, Crunchy Crab Roll, Cheesy California Maki',400,'sushi',0
  UNION ALL SELECT 'Platters','Classic 36pcs','California Maki, Crazy Maki, Tamago Maki, Kani Maki, Tamago Sushi, Kani Sushi',650,'sushi',0
  UNION ALL SELECT 'Platters','Classic 58pcs','California Maki, Crazy Maki, Futo Maki, Tamago Maki, Kani Maki',1010,'sushi',0
  UNION ALL SELECT 'Platters','Latest 58pcs','California Maki, Futo Maki, Cheesy Tempura Roll, Crunchy Crab Roll',1350,'sushi',0
  UNION ALL SELECT 'Meals','Tonkatsu w/ Chahan Rice','',180,'drumstick',0
  UNION ALL SELECT 'Meals','Torikatsu w/ Chahan Rice','',180,'drumstick',0
  UNION ALL SELECT 'Meals','Chicken Teriyaki w/ Chahan Rice','',180,'drumstick',0
  UNION ALL SELECT 'Meals','Karaage w/ Chahan Rice','',180,'drumstick',0
  UNION ALL SELECT 'Meals','Fried Chicken w/ Omu Rice','',205,'drumstick',0
  UNION ALL SELECT 'Meals','Katsudon','',200,'drumstick',0
  UNION ALL SELECT 'Meals','Oyakudon','',250,'drumstick',0
  UNION ALL SELECT 'Starters','Cheesy Gyoza 5pcs','',220,'croissant',0
  UNION ALL SELECT 'Starters','Gyoza 5pcs','',200,'croissant',0
  UNION ALL SELECT 'Starters','Cheesy Takoyaki 6pcs','',200,'croissant',0
  UNION ALL SELECT 'Starters','Takoyaki 6pcs','',180,'croissant',0
  UNION ALL SELECT 'Starters','Samgyup Bites 8pcs','',200,'croissant',0
  UNION ALL SELECT 'Starters','Miso Soup','',30,'croissant',0
  UNION ALL SELECT 'Sides','Tonkatsu Salad','',190,'shrimp',0
  UNION ALL SELECT 'Sides','Kani Salad','',190,'shrimp',0
  UNION ALL SELECT 'Sides','Mixed Tempura','',190,'shrimp',0
  UNION ALL SELECT 'Sides','Kani Tempura 5pcs','',180,'shrimp',0
  UNION ALL SELECT 'Sides','Tempura 5pcs','',220,'shrimp',0
  UNION ALL SELECT 'Bento','Bento A','Plain Rice, California Maki, Tonkatsu, Vegetables',215,'package',0
  UNION ALL SELECT 'Bento','Bento B','Plain Rice, Gyoza, Chicken Teriyaki, Vegetables',215,'package',0
  UNION ALL SELECT 'Bento','Bento C','Plain Rice, Tempura, Torikatsu, Vegetables',215,'package',0
  UNION ALL SELECT 'Bento','Chef Special Bento','California Maki 4pcs, Tonkatsu, Chicken Teriyaki, Gyoza 2pcs, Tempura 2pcs, Plain Rice',350,'package',1
  UNION ALL SELECT 'Filipino','Beef Bulalo','',550,'chef-hat',0
  UNION ALL SELECT 'Filipino','Beef Kare-Kare','',480,'chef-hat',0
  UNION ALL SELECT 'Filipino','Crispy Pata','',750,'chef-hat',0
  UNION ALL SELECT 'Filipino','Beef Kaldereta','',480,'chef-hat',0
  UNION ALL SELECT 'Filipino','Lechon Kawali','',480,'chef-hat',0
  UNION ALL SELECT 'Filipino','Pork Sisig','',300,'chef-hat',0
  UNION ALL SELECT 'Filipino','Chicken Inasal','',200,'chef-hat',0
  UNION ALL SELECT 'Filipino','Plain Rice','',120,'chef-hat',0
  UNION ALL SELECT 'Filipino','Crab Rice','',180,'chef-hat',0
  UNION ALL SELECT 'Filipino','Chahan Rice','',180,'chef-hat',0
  UNION ALL SELECT 'Filipino','Garlic Fried Rice','',180,'chef-hat',0
) AS seed
JOIN categories c ON c.name = seed.category;

INSERT IGNORE INTO stock_items (name,unit,quantity,minimum_quantity) VALUES
('Salmon','kg',0,0),('Nori sheets','pcs',0,0),('Sushi rice','kg',0,0),
('Ebi (shrimp)','g',0,0),('Chicken','kg',0,0);

INSERT IGNORE INTO settings (setting_key,setting_value) VALUES
('vat','1'),('sound','1'),('backup','1'),('qr','1');
